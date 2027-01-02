<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\Controller\RadioController;
use OCA\Jukebox\Db\RadioStation;
use OCA\Jukebox\Http\ResponseBody;
use OCP\Http\Client\IClientService;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;

/**
 * Stations from radio-browser.info, the directory Jukebox finds stations in,
 * as unsaved RadioStation entities.
 */
class RadioBrowser {
	private const API_URL = 'http://de2.api.radio-browser.info/json';
	/**
	 * A station someone listens to without saving it is looked up on every
	 * stream request and now-playing poll; its details rarely change
	 */
	private const STATION_CACHE_SECONDS = 3600;
	/** Remembering a station radio-browser doesn't know spares asking again on each retry */
	private const MISSING_CACHE_SECONDS = 600;
	/** Popular and genre lists shift slowly, and every Radio page visit shows them */
	private const LIST_CACHE_SECONDS = 1800;
	/** How many stations a browse list holds */
	private const LIST_SIZE = 24;

	private ICache $cache;

	public function __construct(
		private IClientService $clientService,
		ICacheFactory $cacheFactory,
		private LoggerInterface $logger,
	) {
		$this->cache = $cacheFactory->createDistributed('jukebox-radio-browser');
	}

	/**
	 * @return list<RadioStation>
	 * @throws \Throwable When radio-browser can't be reached or answers nonsense
	 */
	public function search(string $name): array {
		// A path segment: urlencode's "+" for a space would be searched for literally
		return $this->stationsAt('/stations/byname/' . rawurlencode(trim($name)));
	}

	/**
	 * The station Radio Browser lists with this stream address, or null when
	 * it lists none
	 *
	 * @throws \Throwable When radio-browser can't be reached or answers nonsense
	 */
	public function byUrl(string $streamUrl): ?RadioStation {
		return $this->stationsAt('/stations/byurl?' . http_build_query(['url' => trim($streamUrl)]))[0] ?? null;
	}

	/**
	 * The most played stations, in one country (an ISO 3166 code such as "DE")
	 * or worldwide
	 *
	 * @return list<RadioStation>
	 * @throws \Throwable When radio-browser can't be reached or answers nonsense
	 */
	public function popular(?string $countryCode = null): array {
		$query = ['order' => 'clickcount', 'reverse' => 'true', 'hidebroken' => 'true', 'limit' => self::LIST_SIZE];
		if ($countryCode !== null) {
			$query['countrycode'] = $countryCode;
		}
		return $this->cachedList('/stations/search?' . http_build_query($query));
	}

	/**
	 * The most played stations with this tag, such as "jazz"
	 *
	 * @return list<RadioStation>
	 * @throws \Throwable When radio-browser can't be reached or answers nonsense
	 */
	public function byTag(string $tag): array {
		return $this->cachedList('/stations/search?' . http_build_query([
			'tag' => mb_strtolower(trim($tag)),
			'tagExact' => 'true',
			'order' => 'clickcount',
			'reverse' => 'true',
			'hidebroken' => 'true',
			'limit' => 100,
		]));
	}

	/**
	 * @return list<RadioStation>
	 */
	private function cachedList(string $path): array {
		$key = 'list-' . hash('xxh128', $path);
		/** @var mixed $items */
		$items = $this->cache->get($key);
		if (!is_array($items)) {
			$items = $this->items($path);
			$this->cache->set($key, $items, self::LIST_CACHE_SECONDS);
		}
		$stations = [];
		/** @var mixed $item */
		foreach ($items as $item) {
			$station = is_array($item) ? self::toStation($item) : null;
			if ($station !== null) {
				$stations[] = $station;
				// Someone browsing is about to play one of these
				$this->cache->set('station-' . $station->getRemoteUuid(), $item, self::STATION_CACHE_SECONDS);
			}
		}
		return $stations;
	}

	/**
	 * The station with this radio-browser UUID, or null when radio-browser
	 * doesn't list it (or can't be reached)
	 */
	public function station(string $uuid): ?RadioStation {
		return $this->stations([$uuid])[$uuid] ?? null;
	}

	/**
	 * Stations by radio-browser UUID, asking radio-browser once for every
	 * station not already cached
	 *
	 * @param list<string> $uuids
	 * @return array<string, ?RadioStation> Null for a station radio-browser doesn't list;
	 *                                      none at all when it can't be reached
	 */
	public function stations(array $uuids): array {
		$found = [];
		$missing = [];
		foreach (array_unique($uuids) as $uuid) {
			/** @var mixed $cached */
			$cached = $this->cache->get('station-' . $uuid);
			if (is_array($cached)) {
				$found[$uuid] = self::toStation($cached);
			} elseif ($cached === false) {
				$found[$uuid] = null;
			} else {
				$missing[] = $uuid;
			}
		}

		// Kept well short of the longest address servers accept
		foreach (array_chunk($missing, 50) as $chunk) {
			try {
				$items = $this->items('/stations/byuuid?uuids=' . rawurlencode(implode(',', $chunk)));
			} catch (\Throwable $e) {
				// Not cached: radio-browser being down says nothing about the stations
				$this->logger->warning('Radio Browser lookup failed', ['uuids' => $chunk, 'exception' => $e]);
				continue;
			}
			foreach ($items as $item) {
				$station = self::toStation($item);
				$uuid = $station?->getRemoteUuid();
				if ($station !== null && in_array($uuid, $chunk, true)) {
					$found[$uuid] = $station;
					$this->cache->set('station-' . $uuid, $item, self::STATION_CACHE_SECONDS);
				}
			}
			foreach ($chunk as $uuid) {
				if (!array_key_exists($uuid, $found)) {
					$found[$uuid] = null;
					$this->cache->set('station-' . $uuid, false, self::MISSING_CACHE_SECONDS);
				}
			}
		}
		return $found;
	}

	/**
	 * Count a play on radio-browser, which ranks stations by it. It's a
	 * courtesy, so it gets little time and failures are only logged.
	 */
	public function countClick(string $uuid): void {
		// Radio Browser counts one play per listener a day, and a station that
		// streams in segments asks for its playlist every few seconds
		$key = 'clicked-' . $uuid;
		if ($this->cache->get($key) !== null) {
			return;
		}
		$this->cache->set($key, true, 3600);
		try {
			$this->clientService->newClient()->post(self::API_URL . '/url/' . rawurlencode($uuid), [
				'timeout' => 2,
				'headers' => ['User-Agent' => RadioController::USER_AGENT],
			]);
		} catch (\Throwable $e) {
			$this->logger->warning('Failed to notify RadioBrowser click counter', ['uuid' => $uuid, 'exception' => $e]);
		}
	}

	/**
	 * An unsaved station from one of radio-browser's station objects, or null
	 * for one without a UUID
	 *
	 * @param array<array-key, mixed> $item
	 */
	public static function toStation(array $item): ?RadioStation {
		if (!is_string($item['stationuuid'] ?? null) || $item['stationuuid'] === '') {
			return null;
		}
		$station = new RadioStation();
		$station->setRemoteUuid($item['stationuuid']);
		$station->setName('');
		$station->setStreamUrl('');
		// Radio Browser's names for the same fields
		$station->fill([
			'name' => $item['name'] ?? null,
			'streamUrl' => $item['url_resolved'] ?? null,
			'homepage' => $item['homepage'] ?? null,
			'country' => $item['country'] ?? null,
			'state' => $item['state'] ?? null,
			'language' => $item['language'] ?? null,
			'bitrate' => $item['bitrate'] ?? null,
			'codec' => $item['codec'] ?? null,
			'tags' => $item['tags'] ?? null,
		]);
		$station->setLastUpdated(time());
		// The favicon URL rides along in rawData until the station is saved
		$station->setRawData(json_encode($item, JSON_THROW_ON_ERROR));
		return $station;
	}

	/**
	 * @return list<RadioStation>
	 */
	private function stationsAt(string $path): array {
		$stations = [];
		foreach ($this->items($path) as $item) {
			$station = self::toStation($item);
			if ($station !== null) {
				$stations[] = $station;
			}
		}
		return $stations;
	}

	/**
	 * @return list<array<array-key, mixed>>
	 */
	private function items(string $path): array {
		$response = $this->clientService->newClient()->get(self::API_URL . $path, [
			'headers' => ['User-Agent' => RadioController::USER_AGENT],
		]);
		/** @var mixed $data */
		$data = json_decode(ResponseBody::text($response), true, 512, JSON_THROW_ON_ERROR);
		if (!is_array($data)) {
			return [];
		}
		return array_values(array_filter($data, 'is_array'));
	}
}
