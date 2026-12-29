<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Cron;

use OCA\Jukebox\Controller\RadioController;
use OCA\Jukebox\Db\RadioStation;
use OCA\Jukebox\Db\RadioStationMapper;
use OCA\Jukebox\Http\ResponseBody;
use OCA\Jukebox\Service\StationArtwork;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use OCP\Http\Client\IClientService;
use Psr\Log\LoggerInterface;

/**
 * Gives radio stations a picture: for one just saved, `{userId, uuid}`; with
 * no argument, every station that has none yet.
 *
 * The logo and website come from Radio Browser itself, not from what the
 * browser sent when the station was saved.
 */
class FetchStationArtworkJob extends QueuedJob {
	private const LOOKUP_URL = 'http://de2.api.radio-browser.info/json/stations/byuuid/';

	public function __construct(
		ITimeFactory $time,
		private RadioStationMapper $stations,
		private StationArtwork $artwork,
		private IClientService $clientService,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
	}

	#[\Override]
	protected function run(mixed $argument): void {
		if (is_array($argument) && isset($argument['userId'], $argument['uuid'])) {
			$station = $this->stations->findByRemoteUuid((string)$argument['userId'], (string)$argument['uuid']);
			$stations = $station === null ? [] : [$station];
		} else {
			$stations = $this->stations->findWithoutFavicon();
		}

		foreach ($stations as $station) {
			if (!self::lacksPicture($station)) {
				continue;
			}
			try {
				$listing = $this->lookUp($station->getRemoteUuid());
				$homepage = $this->text($station->getHomepage()) ?? $this->text($listing['homepage'] ?? null);
				$picture = $this->artwork->find($this->text($listing['favicon'] ?? null), $homepage);
				if ($picture !== null) {
					$station->setFavicon($picture);
					$this->stations->update($station);
				}
			} catch (\Throwable $e) {
				$this->logger->warning('Couldn’t find a picture for a radio station: ' . $e->getMessage(), ['uuid' => $station->getRemoteUuid()]);
			}
		}
	}

	private static function lacksPicture(RadioStation $station): bool {
		return $station->getPictureUrl() === null;
	}

	/**
	 * The station as Radio Browser lists it
	 *
	 * @return array<array-key, mixed>
	 */
	private function lookUp(string $uuid): array {
		try {
			$response = $this->clientService->newClient()->get(self::LOOKUP_URL . rawurlencode($uuid), [
				'timeout' => 10,
				'headers' => ['User-Agent' => RadioController::USER_AGENT],
			]);
			/** @var mixed $data */
			$data = json_decode(ResponseBody::text($response), true);
		} catch (\Throwable) {
			return [];
		}
		if (!is_array($data) || !isset($data[0]) || !is_array($data[0])) {
			return [];
		}
		return $data[0];
	}

	private function text(mixed $value): ?string {
		return is_string($value) && trim($value) !== '' ? trim($value) : null;
	}
}
