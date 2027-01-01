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
		return $this->stations('/stations/byname/' . rawurlencode(trim($name)));
	}

	/**
	 * The station with this radio-browser UUID, or null when radio-browser
	 * doesn't list it (or can't be reached)
	 */
	public function station(string $uuid): ?RadioStation {
		$key = 'station-' . $uuid;
		/** @var mixed $cached */
		$cached = $this->cache->get($key);
		if (is_array($cached)) {
			return self::toStation($cached);
		}
		if ($cached === false) {
			return null;
		}

		try {
			$items = $this->items('/stations/byuuid/' . rawurlencode($uuid));
		} catch (\Throwable $e) {
			// Not cached: radio-browser being down says nothing about the station
			$this->logger->warning('Radio Browser lookup failed', ['uuid' => $uuid, 'exception' => $e]);
			return null;
		}
		$item = $items[0] ?? null;
		$station = $item !== null ? self::toStation($item) : null;
		if ($item !== null && $station !== null) {
			$this->cache->set($key, $item, self::STATION_CACHE_SECONDS);
		} else {
			$this->cache->set($key, false, self::MISSING_CACHE_SECONDS);
		}
		return $station;
	}

	/**
	 * Count a play on radio-browser, which ranks stations by it. It's a
	 * courtesy, so it gets little time and failures are only logged.
	 */
	public function countClick(string $uuid): void {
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
	private function stations(string $path): array {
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
