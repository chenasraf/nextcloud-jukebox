<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\Db\Track;
use OCA\Jukebox\Db\TrackMapper;
use OCA\Jukebox\Http\PathSlug;
use OCA\Jukebox\Http\RangedFileResponse;
use OCA\Jukebox\ResponseDefinitions;
use OCA\Jukebox\Service\Lyrics;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\RequestHeader;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\StreamResponse;
use OCP\AppFramework\OCSController;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * @psalm-import-type JukeboxLyrics from ResponseDefinitions
 */
class MusicController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private IAppConfig $config,
		private IL10N $l,
		private TrackMapper $musicMapper,
		private IUserSession $userSession,
		private IRootFolder $rootFolder,
		private LoggerInterface $logger,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * List all tracks for the current user
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{tracks: list<array<string, mixed>>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED, array{message: string}, array{}>
	 *
	 * 200: List of media tracks for current user
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/music/tracks')]
	public function listTracks(): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$tracks = $this->musicMapper->findByUserId($user->getUID());
		return new JSONResponse(['tracks' => array_values(array_map(fn (Track $t) => $t->jsonSerialize(), $tracks))]);
	}

	/**
	 * Stream a track file for playback
	 *
	 * @param int $id Track ID
	 *
	 * @return StreamResponse<Http::STATUS_OK|Http::STATUS_PARTIAL_CONTENT|Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE, array{}>
	 *                                                                                                                          | JSONResponse<Http::STATUS_UNAUTHORIZED, array{message: string}, array{}>
	 *                                                                                                                          | JSONResponse<Http::STATUS_FORBIDDEN, array{message: string}, array{}>
	 *                                                                                                                          | JSONResponse<Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: Whole file returned
	 * 206: Requested byte range returned
	 * 401: User not authenticated
	 * 403: Track does not belong to current user
	 * 404: Track file or record not found
	 * 416: Requested byte range is outside the file
	 *
	 * @psalm-suppress UndefinedAttributeClass RequestHeader is from Nextcloud 32; older servers ignore it
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequestHeader(name: 'range', description: 'The part of the file to send, to seek or pick up where playback stopped')]
	#[ApiRoute(verb: 'GET', url: '/api/music/tracks/{id}/stream')]
	public function streamTrack(int $id): StreamResponse|JSONResponse {
		$this->logger->info('Received request to stream track with ID: ' . $id);

		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$this->logger->info('Streaming track with ID: ' . $id, ['user' => $user->getUID()]);

		try {
			$media = $this->musicMapper->find($user->getUID(), (string)$id);

			$file = $this->rootFolder->get($media->getPath());

			if (!($file instanceof File)) {
				$this->logger->error('Track file not found: ' . $media->getPath());
				throw new NotFoundException();
			}

			return new RangedFileResponse($file, $this->request->getHeader('range'));
		} catch (NotFoundException $e) {
			$this->logger->error('Track file not found for ID: ' . $id, ['exception' => $e]);
			return new JSONResponse(['message' => 'Track not found'], Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Get a track's lyrics: a .lrc file of the same name next to it, else the
	 * lyrics embedded in its tags
	 *
	 * @param int $id Track ID
	 * @return JSONResponse<Http::STATUS_OK, array{lyrics: ?JukeboxLyrics}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: The lyrics, or null when the track has none
	 * 401: Not signed in
	 * 404: Track not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/music/tracks/{id}/lyrics')]
	public function lyrics(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$track = $this->musicMapper->find($user->getUID(), (string)$id);
		} catch (DoesNotExistException) {
			return new JSONResponse(['message' => 'Track not found'], Http::STATUS_NOT_FOUND);
		}

		$sidecar = $this->readSidecarLyrics($track->getPath());
		if ($sidecar !== null && ($parsed = Lyrics::parse($sidecar)) !== null) {
			return new JSONResponse(['lyrics' => ['source' => 'file'] + $parsed]);
		}
		$embedded = $track->getLyrics();
		if ($embedded !== null && ($parsed = Lyrics::parse($embedded)) !== null) {
			return new JSONResponse(['lyrics' => ['source' => 'embedded'] + $parsed]);
		}
		return new JSONResponse(['lyrics' => null]);
	}

	/**
	 * The text of `song.lrc` beside `song.mp3`, if there is one
	 */
	private function readSidecarLyrics(string $trackPath): ?string {
		$base = (string)preg_replace('/\.[^.\/]+$/', '', $trackPath);
		foreach (['.lrc', '.LRC'] as $extension) {
			try {
				$file = $this->rootFolder->get($base . $extension);
				if ($file instanceof File && $file->getSize() <= 512 * 1024) {
					return $file->getContent();
				}
			} catch (NotFoundException|NotPermittedException|LockedException) {
			}
		}
		return null;
	}

	/**
	 * A track's cover art
	 *
	 * @param int $id Track ID
	 * @return DataDisplayResponse<Http::STATUS_OK, array{Content-Type: string}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: The image
	 * 401: Not signed in
	 * 404: No such track, or it has no cover art
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/music/tracks/{id}/art')]
	public function trackArt(int $id): DataDisplayResponse|JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$art = $this->musicMapper->find($user->getUID(), (string)$id)->getAlbumArt();
		} catch (DoesNotExistException) {
			$art = null;
		}
		if ($art === null || $art === '') {
			return new JSONResponse(['message' => 'No cover art'], Http::STATUS_NOT_FOUND);
		}
		$response = new DataDisplayResponse($art, Http::STATUS_OK, ['Content-Type' => Track::imageMime($art)]);
		// The address carries a version of the image, so a changed cover gets a new one
		$response->cacheFor(30 * 24 * 3600, false, true);
		return $response;
	}

	/**
	 * Fetch albums with grouped tracks for current user
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{albums: list<array{
	 *     album: string,
	 *     albumArtist: string,
	 *     year: int|null,
	 *     genre: string,
	 *     cover: string|null,
	 *     tracks: list<array<string, mixed>>
	 * }>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED, array{message: string}, array{}>
	 *
	 * 200: Grouped albums and their tracks
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/music/albums')]
	public function listAlbums(): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$tracks = $this->musicMapper->findByUserId($user->getUID());

		$albums = [];
		/** @var array<string, list<Track>> $albumTracks */
		$albumTracks = [];

		foreach ($tracks as $track) {
			$album = $track->getAlbum() ?? '';
			$albumArtist = $track->getAlbumArtist() ?? '';

			$key = $albumArtist . '|' . $album;

			if (!isset($albums[$key])) {
				$albums[$key] = [
					'album' => $album,
					'albumArtist' => $albumArtist,
					'year' => $track->getYear(),
					'cover' => $track->getAlbumArtUrl(),
					'genre' => $track->getGenre() ?? '',
					'tracks' => [],
				];
			}

			$albumTracks[$key][] = $track;
		}

		foreach ($albumTracks as $key => $list) {
			usort($list, [Track::class, 'compareInAlbum']);
			$albums[$key]['tracks'] = array_map(fn (Track $t) => $t->jsonSerialize(), $list);
		}

		return new JSONResponse(['albums' => array_values($albums)]);
	}

	/**
	 * Fetch a single album by its album & artist
	 *
	 * @param string $artist Encoded artist identifier
	 * @param string $album Encoded album identifier
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{
	 *     album: string,
	 *     albumArtist: string,
	 *     year: int|null,
	 *     cover: string|null,
	 *     genre: string,
	 *     tracks: list<array<string, mixed>>
	 * }, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND|Http::STATUS_INTERNAL_SERVER_ERROR, array{message: string}, array{}>
	 *
	 * 200: Album and its tracks
	 * 400: The artist or album slug doesn't decode
	 * 401: Not signed in
	 * 404: No such album
	 * 500: The album couldn't be read
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/music/albums/{artist}/{album}')]
	public function getAlbumById(string $artist, string $album): JSONResponse {
		try {
			$this->logger->debug('Received request to get album by artist: ' . $artist . ', album: ' . $album);

			$user = $this->userSession->getUser();
			if (!$user) {
				return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
			}

			$decodedArtist = PathSlug::decode($artist);
			$decodedAlbum = PathSlug::decode($album);

			if ($decodedArtist === false) {
				return new JSONResponse(['message' => 'Invalid artist encoding'], Http::STATUS_BAD_REQUEST);
			}
			if ($decodedAlbum === false) {
				return new JSONResponse(['message' => 'Invalid album encoding'], Http::STATUS_BAD_REQUEST);
			}

			$this->logger->debug('Looking up album', ['artist' => $decodedArtist, 'album' => $decodedAlbum]);

			$tracks = $this->musicMapper->findByAlbum($user->getUID(), $decodedArtist, $decodedAlbum);

			if (empty($tracks)) {
				return new JSONResponse(['message' => 'Album not found'], Http::STATUS_NOT_FOUND);
			}

			$first = $tracks[0];

			return new JSONResponse([
				'album' => $first->getAlbum() ?? '',
				'albumArtist' => $first->getAlbumArtist() ?? '',
				'year' => $first->getYear(),
				'cover' => $first->getAlbumArtUrl(),
				'genre' => $first->getGenre() ?? '',
				'tracks' => array_values(array_map(fn (Track $track) => $track->jsonSerialize(), $tracks)),
			]);
		} catch (\Exception $e) {
			$this->logger->error('Failed to get album by ID', ['exception' => $e]);
			return new JSONResponse(['message' => 'Internal server error'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * List the genres in the current user's library
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{genres: list<array{
	 *   name: string,
	 *   trackCount: int,
	 *   cover: string|null
	 * }>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED, array{message: string}, array{}>
	 *
	 * 200: Genres with their track counts
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/music/genres')]
	public function listGenres(): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse(['genres' => $this->musicMapper->listGenres($user->getUID())]);
	}

	/**
	 * Get the tracks of one genre
	 *
	 * @param string $genre The genre name as a URL-safe base64 slug
	 * @return JSONResponse<Http::STATUS_OK, array{name: string, tracks: list<array<string, mixed>>}, array{}>
	 *                                                                                                         |JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED, array{message: string}, array{}>
	 *
	 * 200: The genre's tracks
	 * 400: The slug does not decode to a genre name
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/music/genres/{genre}')]
	public function getGenre(string $genre): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$name = PathSlug::decode($genre);
		if ($name === false) {
			return new JSONResponse(['message' => 'Invalid genre encoding'], Http::STATUS_BAD_REQUEST);
		}

		$tracks = $this->musicMapper->findByGenre($user->getUID(), $name);
		return new JSONResponse([
			'name' => $name,
			'tracks' => array_map(fn (Track $track) => $track->jsonSerialize(), $tracks),
		]);
	}

	/**
	 * Fetch a list of unique artists for the current user
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{artists: list<array{
	 *   name: string,
	 *   cover: string|null,
	 *   genre: string|null,
	 *   trackCount: int,
	 *   added: int
	 * }>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_INTERNAL_SERVER_ERROR, array{message: string}, array{}>
	 *
	 * 200: List of unique artists; `added` is when its newest file last changed (Unix seconds)
	 * 401: Not signed in
	 * 500: The artists couldn't be read
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/music/artists')]
	public function listArtists(): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if (!$user) {
				return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
			}

			$artists = $this->musicMapper->listGroupedArtists($user->getUID());

			return new JSONResponse(['artists' => array_values($artists)]);
		} catch (\Exception $e) {
			$this->logger->error('Failed to list artists', ['exception' => $e]);
			return new JSONResponse(['message' => 'Internal server error'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Fetch a single artist by their ID
	 *
	 * @param string $id Base64-encoded artist name
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{
	 *     name: string,
	 *     cover: string|null,
	 *     genre: string|null,
	 *     tracks: list<array<string, mixed>>,
	 *     albums: list<array{album: string, albumArtist: string, year: int|null, cover: string|null, genre: string|null}>
	 * }, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND|Http::STATUS_INTERNAL_SERVER_ERROR, array{message: string}, array{}>
	 *
	 * 200: Artist details, their albums and tracks
	 * 400: The artist slug doesn't decode
	 * 401: Not signed in
	 * 404: No such artist
	 * 500: The artist couldn't be read
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/music/artists/{id}')]
	public function getArtistById(string $id): JSONResponse {
		$this->logger->info('Received request to get artist by ID: ' . $id);
		try {
			$user = $this->userSession->getUser();
			if (!$user) {
				return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
			}

			$this->logger->info('Getting artist by ID', ['id' => $id, 'user' => $user->getUID()]);
			$decoded = PathSlug::decode($id);

			if ($decoded === false) {
				$this->logger->warning('Invalid artist ID encoding', ['id' => $id]);
				return new JSONResponse(['message' => 'Invalid artist ID encoding'], Http::STATUS_BAD_REQUEST);
			}

			$this->logger->info('Looking up artist', ['artist' => $decoded]);

			$tracks = $this->musicMapper->findByArtist($user->getUID(), $decoded);

			if (empty($tracks)) {
				$this->logger->warning('Artist not found', ['artist' => $decoded]);
				return new JSONResponse(['message' => 'Artist not found'], Http::STATUS_NOT_FOUND);
			}

			$first = $tracks[0];

			// Group albums by "album_artist|album"
			$albums = [];
			foreach ($tracks as $track) {
				$album = $track->getAlbum() ?? '';
				$albumArtist = $track->getAlbumArtist() ?? $track->getArtist() ?? '';
				$key = $albumArtist . '|' . $album;

				if (!isset($albums[$key])) {
					$albums[$key] = [
						'album' => $album,
						'albumArtist' => $albumArtist,
						'year' => $track->getYear(),
						'cover' => $track->getAlbumArtUrl(),
						'genre' => $track->getGenre() ?? null,
					];
				}
			}

			return new JSONResponse([
				'name' => $decoded,
				'cover' => $first->getAlbumArtUrl(),
				'genre' => $first->getGenre() ?? '',
				'tracks' => array_values(array_map(fn (Track $track) => $track->jsonSerialize(), $tracks)),
				'albums' => array_values($albums),
			]);
		} catch (\Exception $e) {
			$this->logger->error('Failed to get artist by ID', ['exception' => $e]);
			return new JSONResponse(['message' => 'Internal server error'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
