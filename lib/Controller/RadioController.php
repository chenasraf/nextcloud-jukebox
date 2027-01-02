<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\Cron\FetchStationArtworkJob;
use OCA\Jukebox\Db\RadioStation;
use OCA\Jukebox\Db\RadioStationMapper;
use OCA\Jukebox\Http\RemoteMedia;
use OCA\Jukebox\Service\RadioBrowser;
use OCA\Jukebox\Service\RadioNowPlaying;
use OCA\Jukebox\Service\RadioStreamProbe;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\StreamResponse;
use OCP\AppFramework\OCSController;
use OCP\BackgroundJob\IJobList;
use OCP\Http\Client\IClientService;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\L10N\IFactory;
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
		private IJobList $jobList,
		private RadioBrowser $radioBrowser,
		private IFactory $l10nFactory,
		private RadioStreamProbe $streamProbe,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * List all saved radio stations for current user, paginated
	 *
	 * @param int $offset Offset for pagination
	 * @param int<1, 200> $limit Number of items to return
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

		$stations = $this->stationMapper->findPaginatedByUserId($user->getUID(), $offset, max(1, min(200, $limit)));
		return new JSONResponse(['stations' => array_values(array_map(fn (RadioStation $s) => $s->jsonSerialize(), $stations))]);
	}

	/**
	 * List all favorited radio stations for current user, paginated
	 *
	 * @param int $offset Offset for pagination
	 * @param int<1, 200> $limit Number of items to return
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

		$stations = $this->stationMapper->findFavoritesByUserId($user->getUID(), $offset, max(1, min(200, $limit)));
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
			$stations = array_map(fn (RadioStation $s) => $s->jsonSerialize(), $this->radioBrowser->search($name));
			return new JSONResponse(['stations' => $stations]);
		} catch (\Throwable $e) {
			return new JSONResponse(['message' => 'Search failed'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Popular stations to browse: the most played in the user's country, from
	 * their locale, and the most played worldwide
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{country: ?string, nearby: list<array<string, mixed>>, worldwide: list<array<string, mixed>>}, array{}>|JSONResponse<Http::STATUS_INTERNAL_SERVER_ERROR, array{message: string}, array{}>
	 *
	 * 200: The stations; `nearby` is empty when the user's locale names no country
	 * 500: Radio Browser couldn't be reached
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/radio/browse/popular')]
	public function popular(): JSONResponse {
		$country = self::countryOf($this->l10nFactory->findLocale());
		try {
			$json = fn (RadioStation $s): array => $s->jsonSerialize();
			return new JSONResponse([
				'country' => $country,
				'nearby' => $country !== null ? array_map($json, $this->radioBrowser->popular($country)) : [],
				'worldwide' => array_map($json, $this->radioBrowser->popular()),
			]);
		} catch (\Throwable $e) {
			$this->logger->warning('Radio Browser popular stations failed', ['exception' => $e]);
			return new JSONResponse(['message' => 'Radio Browser couldn’t be reached'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * The most played stations in a genre
	 *
	 * @param string $tag A genre as Radio Browser tags stations, such as "jazz"
	 * @return JSONResponse<Http::STATUS_OK, array{stations: list<array<string, mixed>>}, array{}>|JSONResponse<Http::STATUS_INTERNAL_SERVER_ERROR, array{message: string}, array{}>
	 *
	 * 200: The stations
	 * 500: Radio Browser couldn't be reached
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/radio/browse/tags/{tag}')]
	public function byTag(string $tag): JSONResponse {
		try {
			return new JSONResponse(['stations' => array_map(fn (RadioStation $s) => $s->jsonSerialize(), $this->radioBrowser->byTag($tag))]);
		} catch (\Throwable $e) {
			$this->logger->warning('Radio Browser genre search failed', ['tag' => $tag, 'exception' => $e]);
			return new JSONResponse(['message' => 'Radio Browser couldn’t be reached'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * The country in a locale such as "de_DE" or "pt_BR", or null for one
	 * that names none, such as "de"
	 */
	public static function countryOf(string $locale): ?string {
		return preg_match('/^[a-z]{2,3}(?:_[A-Za-z]{4})?_([A-Z]{2})\b/', $locale, $m) === 1 ? $m[1] : null;
	}

	/**
	 * The user's saved station, or the station as radio-browser lists it, so
	 * a station plays before anyone saves it
	 */
	private function findStation(string $userId, string $uuid): ?RadioStation {
		return $this->stationMapper->findByRemoteUuid($userId, $uuid) ?? $this->radioBrowser->station($uuid);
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
			// Finding its picture can take a while: it's looked up in the background
			$this->jobList->add(FetchStationArtworkJob::class, ['userId' => $user->getUID(), 'uuid' => $remoteUuid]);

			return new JSONResponse(['station' => $stationEntity->jsonSerialize()]);
		} catch (\Throwable $e) {
			$this->logger->error('Failed to add station', ['exception' => $e]);
			return new JSONResponse(['message' => 'Failed to add station'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Save a station by its stream address
	 *
	 * A station Radio Browser lists with this address is saved as Radio Browser
	 * lists it. Any other stream is saved as the user's own station, named from
	 * `name`, the name the stream gives itself, or its server's address.
	 *
	 * @param string $url The station's stream address
	 * @param string|null $name The station's name; the stream's own name when left out
	 * @return JSONResponse<Http::STATUS_OK|Http::STATUS_CREATED, array{station: array<string, mixed>}, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_INTERNAL_SERVER_ERROR, array{message: string}, array{}>
	 *
	 * 201: Station saved
	 * 200: The user already has this station
	 * 400: Not a web address, the stream can't be reached, or it's a web page rather than a stream
	 * 401: Not signed in
	 * 500: The station couldn't be saved
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/radio/stations/from-url')]
	public function addByUrl(string $url, ?string $name = null): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$userId = $user->getUID();
		$url = trim($url);
		if (!filter_var($url, FILTER_VALIDATE_URL) || preg_match('#^https?://#i', $url) !== 1) {
			return new JSONResponse(['message' => 'Not a web address'], Http::STATUS_BAD_REQUEST);
		}
		$name = $name !== null && trim($name) !== '' ? trim($name) : null;

		try {
			$listed = $this->radioBrowser->byUrl($url);
		} catch (\Throwable $e) {
			// Saved as the user's own station instead
			$this->logger->warning('Radio Browser lookup by stream address failed', ['exception' => $e]);
			$listed = null;
		}

		$uuid = $listed?->getRemoteUuid() ?? RadioStation::customUuid($url);
		$saved = $this->stationMapper->findByRemoteUuid($userId, $uuid);
		if ($saved !== null) {
			return new JSONResponse(['station' => $saved->jsonSerialize()], Http::STATUS_OK);
		}

		if ($listed !== null) {
			$station = $listed;
			if ($name !== null) {
				$station->setName($name);
			}
		} else {
			try {
				$stream = $this->streamProbe->probe($url);
			} catch (\Throwable $e) {
				$this->logger->info('Couldn’t reach a radio stream', ['url' => $url, 'exception' => $e]);
				return new JSONResponse(['message' => 'The stream couldn’t be reached'], Http::STATUS_BAD_REQUEST);
			}
			if (RadioStreamProbe::isWebPage($stream['contentType'])) {
				return new JSONResponse(['message' => 'That’s a web page, not a stream'], Http::STATUS_BAD_REQUEST);
			}
			$station = new RadioStation();
			$station->setRemoteUuid($uuid);
			$station->setName($name ?? $stream['name'] ?? (string)parse_url($url, PHP_URL_HOST));
			$station->setStreamUrl($url);
			$station->setHomepage($stream['homepage']);
			$station->setTags($stream['genre']);
			$station->setBitrate($stream['bitrate']);
			$station->setCodec($stream['codec']);
			$station->setRawData(json_encode(['custom' => true], JSON_THROW_ON_ERROR));
		}

		try {
			$station->setUserId($userId);
			$station->setLastUpdated(time());
			$this->stationMapper->insert($station);
		} catch (\Throwable $e) {
			$this->logger->error('Failed to add station', ['exception' => $e]);
			return new JSONResponse(['message' => 'Failed to add station'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
		$this->jobList->add(FetchStationArtworkJob::class, ['userId' => $userId, 'uuid' => $uuid]);
		return new JSONResponse(['station' => $station->jsonSerialize()], Http::STATUS_CREATED);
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
	 * What a station is playing right now, when its stream says
	 *
	 * @param string $uuid The station's Radio Browser UUID
	 * @return JSONResponse<Http::STATUS_OK, array{title: ?string}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: The song ("Artist - Title" as the station sends it), or null when the station doesn't say
	 * 401: Not signed in
	 * 404: The user hasn't saved the station and Radio Browser doesn't list it
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/radio/{uuid}/now-playing')]
	public function nowPlaying(string $uuid): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$station = $this->findStation($user->getUID(), $uuid);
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
	 * @return StreamResponse<Http::STATUS_OK|Http::STATUS_PARTIAL_CONTENT|Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: The station's audio, as it plays
	 * 206: Part of it, when the browser asks for a range and the station allows one
	 * 416: The asked-for range is past what the station has
	 * 400: The station has no stream address
	 * 401: Not signed in
	 * 404: The user hasn't saved the station and Radio Browser doesn't list it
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

		$station = $this->findStation($user->getUID(), $uuid);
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

		if (!$station->isCustom()) {
			$this->radioBrowser->countClick($uuid);
		}

		// Cache-busting, so no cache between here and the station replays old audio
		$separator = str_contains($streamUrl, '?') ? '&' : '?';
		return new RemoteMedia(
			$this->httpClientService,
			$this->logger,
			$streamUrl . $separator . '_t=' . time(),
			['User-Agent' => self::USER_AGENT],
			['Content-Type'],
			[
				'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
				'Pragma' => 'no-cache',
				'Expires' => '0',
				'X-Accel-Buffering' => 'no',
			],
		);
	}
}
