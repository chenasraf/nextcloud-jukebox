<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\Db\RadioStation;
use OCA\Jukebox\Db\RadioStationMapper;
use OCA\Jukebox\Http\ResponseBody;
use OCP\Http\Client\IClientService;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

class RadioSourcesService {
	private const API_URL = 'http://de2.api.radio-browser.info/json/stations';

	public function __construct(
		private LoggerInterface $logger,
		private RadioStationMapper $stationMapper,
		private IClientService $httpClientService,
		private IDBConnection $db,
	) {
	}

	/**
	 * Fetch and persist internet radio stations for the given user.
	 *
	 * @param string $userId
	 * @param int $startOffset Optional offset to start from (default: 0)
	 * @return int Number of imported or updated stations
	 */
	public function importStations(string $userId, int $startOffset = 0): int {
		$client = $this->httpClientService->newClient();
		$count = 0;
		$limit = 200;
		$offset = $startOffset;

		try {
			while (true) {
				$this->logger->info("Fetching radio stations with limit $limit and offset $offset");

				$response = $client->post(
					'http://de2.api.radio-browser.info/json/stations/search',
					[
						'headers' => [
							'User-Agent' => 'Nextcloud-Jukebox/1.0 (+https://github.com/chenasraf/nextcloud-jukebox)',
							'Content-Type' => 'application/json',
						],
						'body' => json_encode([
							'limit' => $limit,
							'offset' => $offset,
						], JSON_THROW_ON_ERROR),
					]
				);

				/** @var mixed $stations */
				$stations = json_decode(ResponseBody::text($response), true, 512, JSON_THROW_ON_ERROR);
				if (!is_array($stations) || $stations === []) {
					break;
				}

				$this->db->beginTransaction();
				/** @var mixed $data */
				foreach ($stations as $data) {
					try {
						if (!is_array($data)) {
							continue;
						}
						$uuid = $data['stationuuid'] ?? null;
						if (!is_string($uuid) || $uuid === '') {
							continue;
						}

						$existing = $this->stationMapper->findByRemoteUuid($userId, $uuid);
						$station = $existing ?? new RadioStation();

						$station->setRemoteUuid($uuid);
						$station->setName('');
						$station->setStreamUrl('');
						// Radio Browser's names for the same fields
						$station->fill([
							'name' => $data['name'] ?? null,
							'streamUrl' => $data['url_resolved'] ?? null,
							'homepage' => $data['homepage'] ?? null,
							'country' => $data['country'] ?? null,
							'state' => $data['state'] ?? null,
							'language' => $data['language'] ?? null,
							'bitrate' => $data['bitrate'] ?? null,
							'codec' => $data['codec'] ?? null,
							'tags' => $data['tags'] ?? null,
						]);
						$station->setRawData(json_encode($data, JSON_THROW_ON_ERROR));
						$station->setUserId($userId);
						$station->setLastUpdated(time());

						/** @var mixed $favicon */
						$favicon = $data['favicon'] ?? null;
						if ($existing === null && is_string($favicon) && filter_var($favicon, FILTER_VALIDATE_URL) !== false) {
							// Nextcloud's HTTP client refuses addresses on the local network
							try {
								$station->setFavicon(StationArtwork::dataUrl(ResponseBody::text($client->get($favicon), 512_000)));
							} catch (\Throwable $e) {
								$this->logger->debug('Failed to fetch favicon for station: ' . $uuid, ['exception' => $e]);
							}
						}

						$this->stationMapper->insertOrUpdate($station);
						$count++;
						$this->logger->info("Processed radio station {$count}: {$station->getName()} ({$station->getRemoteUuid()})");
					} catch (\Throwable $e) {
						$this->logger->error('Failed to process radio station', [
							'station' => $data,
							'exception' => $e,
						]);
					}
				}
				$this->db->commit();
				$this->logger->info("Processed $count stations so far");

				$offset += $limit;
			}
		} catch (\Throwable $e) {
			$this->db->rollBack();
			$this->logger->error('Failed to import radio stations transactionally', ['exception' => $e]);
			return 0;
		}

		return $count;
	}
}
