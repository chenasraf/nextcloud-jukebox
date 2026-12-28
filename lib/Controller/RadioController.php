<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\Db\RadioStation;
use OCA\Jukebox\Db\RadioStationMapper;
use OCA\Jukebox\Http\ResponseBody;
use OCA\Jukebox\Service\RadioNowPlaying;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\StreamResponse;
use OCP\AppFramework\OCSController;
use OCP\Http\Client\IClientService;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * @psalm-api The router calls the actions
 */
class RadioController extends OCSController {
	public const USER_AGENT = 'Nextcloud-Jukebox/1.0 (+https://github.com/chenasraf/nextcloud-jukebox)';

	public function __construct(
		string $appName,
		IRequest $request,
		private RadioStationMapper $stationMapper,
		private IUserSession $userSession,
		private IClientService $httpClientService,
		private LoggerInterface $logger,
		private RadioNowPlaying $nowPlaying,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * List all saved radio stations for current user, paginated
	 *
	 * @param int $offset Offset for pagination
	 * @param int $limit Number of items to return
	 * @return JSONResponse<Http::STATUS_OK, array{stations: list<array<string, mixed>>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED, array{message: string}, array{}>
	 *
	 * 200: List of radio stations returned
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/radio/stations')]
	public function index(int $offset = 0, int $limit = 50): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$stations = $this->stationMapper->findPaginatedByUserId($user->getUID(), $offset, $limit);
		return new JSONResponse(['stations' => array_values(array_map(fn (RadioStation $s) => $s->jsonSerialize(), $stations))]);
	}

	/**
	 * List all favorited radio stations for current user, paginated
	 *
	 * @param int $offset Offset for pagination
	 * @param int $limit Number of items to return
	 * @return JSONResponse<Http::STATUS_OK, array{stations: list<array<string, mixed>>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED, array{message: string}, array{}>
	 *
	 * 200: List of radio stations returned
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/radio/favorites')]
	public function favorites(int $offset = 0, int $limit = 50): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$stations = $this->stationMapper->findFavoritesByUserId($user->getUID(), $offset, $limit);
		return new JSONResponse(['stations' => array_values(array_map(fn (RadioStation $s) => $s->jsonSerialize(), $stations))]);
	}

	/**
	 * Search radio stations from Radio Browser by name
	 *
	 * @param string $name Name or partial name of the radio station
	 * @return JSONResponse<Http::STATUS_OK, array{stations: list<array<string, mixed>>}, array{}>|JSONResponse<Http::STATUS_INTERNAL_SERVER_ERROR, array{message: string}, array{}>
	 *
	 * 200: Matching radio stations returned
	 * 500: Radio Browser couldn't be reached
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/radio/search/{name}')]
	public function search(string $name): JSONResponse {
		try {
			$client = $this->httpClientService->newClient();
			$response = $client->get('http://de2.api.radio-browser.info/json/stations/byname/' . urlencode($name), [
				'headers' => [
					'User-Agent' => self::USER_AGENT
				],
			]);
			/** @var mixed $data */
			$data = json_decode(ResponseBody::text($response), true, 512, JSON_THROW_ON_ERROR);

			$stations = [];
			foreach (is_array($data) ? $data : [] as $item) {
				if (!is_array($item) || !is_string($item['stationuuid'] ?? null)) {
					continue;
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

				$stations[] = $station->jsonSerialize();
			}

			return new JSONResponse(['stations' => $stations]);
		} catch (\Throwable $e) {
			return new JSONResponse(['message' => 'Search failed'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * A saved radio station
	 *
	 * @param string $uuid UUID of the radio station
	 * @return JSONResponse<Http::STATUS_OK, array{station: array<string, mixed>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: Radio station returned
	 * 401: Not signed in
	 * 404: No such saved station
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/radio/{uuid}')]
	public function getByUuid(string $uuid): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$station = $this->stationMapper->findByRemoteUuid($user->getUID(), $uuid);
		if ($station === null) {
			return new JSONResponse(['message' => 'Station not found'], Http::STATUS_NOT_FOUND);
		}
		return new JSONResponse(['station' => $station->jsonSerialize()]);
	}

	/**
	 * Add a radio station to the database
	 *
	 * @param array<string, mixed> $station Data to add the station
	 * @return JSONResponse<Http::STATUS_OK, array{station: array<string, mixed>}, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_INTERNAL_SERVER_ERROR, array{message: string}, array{}>
	 *
	 * 200: Station was added successfully
	 * 400: The station has no remoteUuid
	 * 401: Not signed in
	 * 500: The station couldn't be saved
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/radio/stations')]
	public function addByUuid(array $station): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$remoteUuid = $station['remoteUuid'] ?? null;
			if (!is_string($remoteUuid) || $remoteUuid === '') {
				return new JSONResponse(['message' => 'The station has no remoteUuid'], Http::STATUS_BAD_REQUEST);
			}
			$stationEntity = new RadioStation();
			$stationEntity->setUserId($user->getUID());
			$stationEntity->setRemoteUuid($remoteUuid);
			$stationEntity->setName('');
			$stationEntity->setStreamUrl('');
			$stationEntity->fill($station);
			$stationEntity->setLastUpdated(time());

			unset($station['rawData']);
			unset($station['favorited']);

			$stationEntity->setRawData(json_encode($station, JSON_THROW_ON_ERROR));

			$this->stationMapper->insert($stationEntity);

			return new JSONResponse(['station' => $stationEntity->jsonSerialize()]);
		} catch (\Throwable $e) {
			$this->logger->error('Failed to add station', ['exception' => $e]);
			return new JSONResponse(['message' => 'Failed to add station'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Update an existing radio station by UUID
	 *
	 * @param string $uuid UUID of the station to update
	 * @param array<string, mixed> $station Data to add the station
	 * @return JSONResponse<Http::STATUS_OK, array{station: array<string, mixed>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND|Http::STATUS_INTERNAL_SERVER_ERROR, array{message: string}, array{}>
	 *
	 * 200: Station was updated
	 * 401: Not signed in
	 * 404: No such saved station
	 * 500: The station couldn't be saved
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/radio/stations/{uuid}')]
	public function updateByUuid(string $uuid, array $station): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$stationEntity = $this->stationMapper->findByRemoteUuid($user->getUID(), $uuid);

			if (!$stationEntity) {
				$this->logger->warning('Station not found for update', ['uuid' => $uuid, 'user' => $user->getUID()]);
				return new JSONResponse(['message' => 'Station "' . $uuid . '" not found'], Http::STATUS_NOT_FOUND);
			}

			// Only what the request names changes
			$modified = $stationEntity->fill(array_filter($station, fn (mixed $v): bool => $v !== null));
			if (isset($station['favorited'])) {
				$stationEntity->setFavorited((bool)$station['favorited']);
				$modified = true;
			}
			if (array_key_exists('groups', $station) && is_array($station['groups'])) {
				$stationEntity->setGroups($station['groups']);
				$modified = true;
			}

			if ($modified) {
				$stationEntity->setLastUpdated(time());
			}

			$this->stationMapper->update($stationEntity);

			return new JSONResponse(['station' => $stationEntity->jsonSerialize()]);
		} catch (\Throwable $e) {
			$this->logger->error('Failed to update station', ['exception' => $e]);
			return new JSONResponse(['message' => 'Failed to update station'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Remove a saved radio station by its UUID
	 *
	 * @param string $uuid Remote UUID of the radio station
	 * @return JSONResponse<Http::STATUS_OK|Http::STATUS_NOT_FOUND|Http::STATUS_UNAUTHORIZED|Http::STATUS_INTERNAL_SERVER_ERROR, array{message: string}, array{}>
	 *
	 * 200: Station deleted
	 * 401: Unauthenticated
	 * 404: Station not found
	 * 500: The station couldn't be deleted
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/radio/stations/{uuid}')]
	public function deleteByUuid(string $uuid): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$station = $this->stationMapper->findByRemoteUuid($user->getUID(), $uuid);
			if (!$station) {
				return new JSONResponse(['message' => 'Station not found'], Http::STATUS_NOT_FOUND);
			}

			$this->stationMapper->delete($station);

			return new JSONResponse(['message' => 'Station deleted'], Http::STATUS_OK);
		} catch (\Throwable $e) {
			$this->logger->error('Failed to delete station', ['exception' => $e]);
			return new JSONResponse(['message' => 'Failed to delete station'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * What a saved station is playing right now, when its stream says
	 *
	 * @param string $uuid The station's Radio Browser UUID
	 * @return JSONResponse<Http::STATUS_OK, array{title: ?string}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: The song ("Artist - Title" as the station sends it), or null when the station doesn't say
	 * 401: Not signed in
	 * 404: No such saved station
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/radio/{uuid}/now-playing')]
	public function nowPlaying(string $uuid): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$station = $this->stationMapper->findByRemoteUuid($user->getUID(), $uuid);
		if (!$station) {
			return new JSONResponse(['message' => 'Station not found'], Http::STATUS_NOT_FOUND);
		}
		$url = $station->getStreamUrl();
		return new JSONResponse(['title' => $url ? $this->nowPlaying->title($url) : null]);
	}

	/**
	 * Stream a radio station by its UUID
	 *
	 * @param string $uuid UUID of the radio station
	 * @return StreamResponse<Http::STATUS_OK, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND|Http::STATUS_INTERNAL_SERVER_ERROR, array{message: string}, array{}>
	 *
	 * 200: Streaming audio content
	 * 400: The station has no stream address
	 * 401: Not signed in
	 * 404: No such saved station
	 * 500: Internal error while fetching stream
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/radio/{uuid}/stream')]
	public function streamByUuid(string $uuid): StreamResponse|JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(
				['message' => 'Unauthenticated'],
				Http::STATUS_UNAUTHORIZED,
				[]
			);
		}

		$station = $this->stationMapper->findByRemoteUuid($user->getUID(), $uuid);
		if (!$station) {
			return new JSONResponse(
				['message' => 'Station not found'],
				Http::STATUS_NOT_FOUND,
				[]
			);
		}

		$streamUrl = $station->getStreamUrl();
		if (!$streamUrl) {
			return new JSONResponse(
				['message' => 'Station has no stream URL'],
				Http::STATUS_BAD_REQUEST,
				[]
			);
		}

		// Fire-and-forget POST to increment click count on Radio Browser
		try {
			$client = $this->httpClientService->newClient();
			$client->post('http://162.55.180.156/json/url/' . urlencode($uuid), [
				'timeout' => 5,
				'headers' => [
					'User-Agent' => self::USER_AGENT,
				],
			]);
		} catch (\Throwable $e) {
			$this->logger->warning('Failed to notify RadioBrowser click counter', ['uuid' => $uuid, 'exception' => $e]);
		}

		try {
			// Add cache-busting to the stream URL to prevent server-side caching
			$separator = strpos($streamUrl, '?') !== false ? '&' : '?';
			$cacheBustedUrl = $streamUrl . $separator . '_t=' . time();

			$stream = @fopen($cacheBustedUrl, 'rb');
			if (!$stream) {
				throw new \RuntimeException('Unable to open stream');
			}

			$headers = @get_headers($cacheBustedUrl, true);
			$contentType = is_array($headers) && isset($headers['Content-Type'])
				? (is_array($headers['Content-Type']) ? $headers['Content-Type'][0] : $headers['Content-Type'])
				: 'audio/mpeg';

			$response = new StreamResponse($stream);
			$response->addHeader('Content-Type', $contentType);
			$response->addHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
			$response->addHeader('Pragma', 'no-cache');
			$response->addHeader('Expires', '0');
			$response->addHeader('X-Accel-Buffering', 'no');
			$response->addHeader('Content-Transfer-Encoding', 'binary');
			return $response;
		} catch (\Throwable $e) {
			$this->logger->error('Failed to stream station', ['exception' => $e, 'uuid' => $uuid]);
			return new JSONResponse(
				['message' => 'Unable to fetch stream'],
				Http::STATUS_INTERNAL_SERVER_ERROR,
				[]
			);
		}
	}
}
