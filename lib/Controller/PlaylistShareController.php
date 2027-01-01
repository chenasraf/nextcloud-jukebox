<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\Db\BookChapterMapper;
use OCA\Jukebox\Db\BookMapper;
use OCA\Jukebox\Db\PlaylistMapper;
use OCA\Jukebox\Db\PlaylistShare;
use OCA\Jukebox\Db\PlaylistShareMapper;
use OCA\Jukebox\Db\PodcastEpisodeMapper;
use OCA\Jukebox\Db\PodcastSubscriptionMapper;
use OCA\Jukebox\Db\RadioStationMapper;
use OCA\Jukebox\Db\Track;
use OCA\Jukebox\Db\TrackMapper;
use OCA\Jukebox\Db\VideoMapper;
use OCA\Jukebox\Http\RangedFileResponse;
use OCA\Jukebox\Http\RemoteMedia;
use OCA\Jukebox\Service\PlaylistAccess;
use OCA\Jukebox\Service\PodcastDownloader;
use OCA\Jukebox\Service\RadioBrowser;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\RequestHeader;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\FileDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\StreamResponse;
use OCP\AppFramework\OCSController;
use OCP\DB\Exception as DbException;
use OCP\Files\File;
use OCP\Files\IMimeTypeDetector;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Http\Client\IClientService;
use OCP\IGroupManager;
use OCP\IPreview;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Sharing playlists with other users and groups, and playing a shared
 * playlist's media: the owner's files stream to the people it's shared with
 * through here, checked against the share each time, so they need no access
 * to the owner's files.
 *
 * @psalm-api The router calls the actions
 */
class PlaylistShareController extends OCSController {
	private const USER_AGENT = 'Nextcloud Jukebox';

	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private PlaylistMapper $playlists,
		private PlaylistShareMapper $shares,
		private PlaylistAccess $access,
		private IUserManager $userManager,
		private IGroupManager $groupManager,
		private TrackMapper $tracks,
		private BookMapper $books,
		private BookChapterMapper $chapters,
		private VideoMapper $videos,
		private PodcastEpisodeMapper $episodes,
		private PodcastSubscriptionMapper $subscriptions,
		private RadioStationMapper $stations,
		private PodcastDownloader $downloader,
		private IRootFolder $rootFolder,
		private IMimeTypeDetector $mimeTypeDetector,
		private IPreview $preview,
		private IClientService $clientService,
		private LoggerInterface $logger,
		private RadioBrowser $radioBrowser,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Who a playlist is shared with
	 *
	 * @param int $id Playlist ID
	 * @return JSONResponse<Http::STATUS_OK, array{shares: list<array{id: int, type: string, with: string, name: string}>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: The shares
	 * 401: Not signed in
	 * 404: No such playlist of yours
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/playlists/{id}/shares')]
	public function index(int $id): JSONResponse {
		$userId = $this->userSession->getUser()?->getUID();
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		if ($this->playlists->findOne($userId, $id) === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		return new JSONResponse(['shares' => array_map(fn (PlaylistShare $s) => $this->shareJson($s), $this->shares->findForPlaylist($id))]);
	}

	/**
	 * Share a playlist, read-only, with a user or a group
	 *
	 * Sharing again with the same user or group returns the share there is.
	 *
	 * @param int $id Playlist ID
	 * @param string $type 'user' or 'group'
	 * @param string $with The user's or group's id
	 * @return JSONResponse<Http::STATUS_OK, array{share: array{id: int, type: string, with: string, name: string}}, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: Shared
	 * 400: No such user or group, or it's yourself
	 * 401: Not signed in
	 * 404: No such playlist of yours
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/playlists/{id}/shares')]
	public function create(int $id, string $type, string $with): JSONResponse {
		$userId = $this->userSession->getUser()?->getUID();
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		if ($this->playlists->findOne($userId, $id) === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		$valid = match ($type) {
			PlaylistShare::USER => $with !== $userId && $this->userManager->userExists($with),
			PlaylistShare::GROUP => $this->groupManager->groupExists($with),
			default => false,
		};
		if (!$valid) {
			return new JSONResponse(['error' => 'No such user or group'], Http::STATUS_BAD_REQUEST);
		}
		foreach ($this->shares->findForPlaylist($id) as $existing) {
			if ($existing->getShareType() === $type && $existing->getShareWith() === $with) {
				return new JSONResponse(['share' => $this->shareJson($existing)]);
			}
		}
		$share = new PlaylistShare();
		$share->setPlaylistId($id);
		$share->setShareType($type);
		$share->setShareWith($with);
		$share->setCreated(time());
		try {
			$share = $this->shares->insert($share);
		} catch (DbException $e) {
			if ($e->getReason() !== DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
		}
		return new JSONResponse(['share' => $this->shareJson($share)]);
	}

	/**
	 * Stop sharing a playlist with someone
	 *
	 * @param int $id Playlist ID
	 * @param int $shareId The share
	 * @return JSONResponse<Http::STATUS_OK, array{deleted: bool}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: No longer shared
	 * 401: Not signed in
	 * 404: No such playlist of yours, or no such share of it
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/playlists/{id}/shares/{shareId}')]
	public function destroy(int $id, int $shareId): JSONResponse {
		$userId = $this->userSession->getUser()?->getUID();
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		if ($this->playlists->findOne($userId, $id) === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		foreach ($this->shares->findForPlaylist($id) as $share) {
			if ($share->getId() === $shareId) {
				$this->shares->delete($share);
				return new JSONResponse(['deleted' => true]);
			}
		}
		return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
	}

	/**
	 * Play something in a playlist you own or that's shared with you
	 *
	 * Songs, videos, audiobook chapters and downloaded episodes stream from
	 * the owner's files; other episodes and stations from where they're published.
	 *
	 * @param int $id Playlist ID
	 * @param string $type track, video, podcast, radio or chapter
	 * @param string $mediaId The media's id (a station's Radio Browser UUID, a chapter's "bookId:position")
	 * @return StreamResponse<Http::STATUS_OK|Http::STATUS_PARTIAL_CONTENT|Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: Whole file returned
	 * 206: Requested byte range returned
	 * 401: Not signed in
	 * 404: No such playlist for you, it doesn't hold that, or the file is gone
	 * 416: Requested byte range is outside the file
	 *
	 * @psalm-suppress UndefinedAttributeClass RequestHeader is from Nextcloud 32; older servers ignore it
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequestHeader(name: 'range', description: 'The part of the file to send, to seek or pick up where playback stopped')]
	#[ApiRoute(verb: 'GET', url: '/api/playlists/{id}/media/{type}/{mediaId}/stream')]
	public function stream(int $id, string $type, string $mediaId): StreamResponse|JSONResponse {
		$owner = $this->ownerFor($id, $type, $mediaId);
		if ($owner === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		$range = $this->request->getHeader('range');
		try {
			switch ($type) {
				case 'track':
					return $this->fileResponse($this->tracks->find($owner, $mediaId)->getPath(), $range);
				case 'video':
					return $this->fileResponse($this->videos->find($owner, $mediaId)->getPath(), $range);
				case 'podcast':
					$episode = $this->episodes->find($owner, (int)$mediaId);
					$local = $this->downloader->localFile($episode);
					if ($local !== null) {
						return new RangedFileResponse($local, $range, $this->mimeTypeDetector->detect($local->getName()));
					}
					return $this->remote((string)$episode->getMediaUrl(), $range);
				case 'chapter':
					// The whole file the chapter is in: the player starts and stops at the chapter
					[$bookId, $position] = array_map('intval', explode(':', $mediaId . ':'));
					$book = $this->books->find($owner, $bookId);
					foreach ($this->chapters->findByBookId($book->getId()) as $chapter) {
						if ($chapter->getPosition() === $position) {
							return $this->fileResponse($chapter->getPath(), $range);
						}
					}
					break;
				case 'radio':
					// A station the owner never saved is found on Radio Browser
					$station = $this->stations->findByRemoteUuid($owner, $mediaId) ?? $this->radioBrowser->station($mediaId);
					if ($station === null) {
						break;
					}
					return $this->remote($station->getStreamUrl(), '', live: true);
			}
		} catch (DoesNotExistException|NotFoundException) {
		}
		return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
	}

	/**
	 * The cover of a song, episode or audiobook chapter, or the poster of a
	 * video, in a playlist you own or that's shared with you
	 *
	 * @param int $id Playlist ID
	 * @param string $type track, video, podcast or chapter
	 * @param string $mediaId The media's id
	 * @return DataDisplayResponse<Http::STATUS_OK, array{Content-Type: string}>|FileDisplayResponse<Http::STATUS_OK, array{Content-Type: string}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: The image
	 * 401: Not signed in
	 * 404: No such playlist for you, it doesn't hold that, or there's no image
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/playlists/{id}/media/{type}/{mediaId}/art')]
	public function art(int $id, string $type, string $mediaId): DataDisplayResponse|FileDisplayResponse|JSONResponse {
		$owner = $this->ownerFor($id, $type, $mediaId);
		if ($owner === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		if ($type === 'podcast' || $type === 'chapter') {
			return $this->coverResponse($owner, $type, $mediaId);
		}
		try {
			$media = match ($type) {
				'track' => $this->tracks->find($owner, $mediaId),
				'video' => $this->videos->find($owner, $mediaId),
				default => null,
			};
		} catch (DoesNotExistException) {
			$media = null;
		}
		if ($media === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		// PostgreSQL hands a blob over as a stream
		/** @var mixed $art */
		$art = $media instanceof Track ? $media->getAlbumArt() : $media->getThumbnail();
		if (is_resource($art)) {
			$art = stream_get_contents($art);
		}
		if (is_string($art) && $art !== '') {
			$response = new DataDisplayResponse($art, Http::STATUS_OK, ['Content-Type' => Track::imageMime($art)]);
		} elseif ($media instanceof Track) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		} else {
			try {
				$file = $this->rootFolder->get($media->getPath());
				if (!($file instanceof File) || !$this->preview->isAvailable($file)) {
					return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
				}
				$image = $this->preview->getPreview($file, 640, 360);
			} catch (NotFoundException) {
				return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
			}
			$response = new FileDisplayResponse($image, Http::STATUS_OK, ['Content-Type' => $image->getMimeType()]);
		}
		$response->cacheFor(24 * 3600, false, true);
		return $response;
	}

	/**
	 * An episode's podcast cover, or a chapter's book cover, as the owner keeps it
	 *
	 * @return DataDisplayResponse<Http::STATUS_OK, array{Content-Type: string}>|JSONResponse<Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 */
	private function coverResponse(string $owner, string $type, string $mediaId): DataDisplayResponse|JSONResponse {
		try {
			if ($type === 'podcast') {
				$subscriptionId = $this->episodes->find($owner, (int)$mediaId)->getSubscriptionId();
				/** @var mixed $art */
				$art = $this->subscriptions->find($owner, $subscriptionId)->getImage();
			} else {
				[$bookId] = explode(':', $mediaId);
				/** @var mixed $art */
				$art = $this->books->find($owner, (int)$bookId)->getCover();
			}
		} catch (DoesNotExistException) {
			$art = null;
		}
		// PostgreSQL hands a blob over as a stream
		if (is_resource($art)) {
			$art = stream_get_contents($art);
		}
		if (!is_string($art) || $art === '') {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		$response = new DataDisplayResponse($art, Http::STATUS_OK, ['Content-Type' => Track::imageMime($art)]);
		$response->cacheFor(24 * 3600, false, true);
		return $response;
	}

	/**
	 * The playlist's owner, when the signed-in user may play this media
	 * through it
	 */
	private function ownerFor(int $playlistId, string $type, string $mediaId): ?string {
		$userId = $this->userSession->getUser()?->getUID();
		if ($userId === null) {
			return null;
		}
		$playlist = $this->access->readable($userId, $playlistId);
		if ($playlist === null || !$this->access->holds($playlist, $type, $mediaId)) {
			return null;
		}
		return $playlist->getUserId();
	}

	/**
	 * @throws NotFoundException
	 */
	private function fileResponse(string $path, string $range): RangedFileResponse {
		$file = $this->rootFolder->get($path);
		if (!($file instanceof File)) {
			throw new NotFoundException();
		}
		// Browsers decide playability from the type, and .m4b is not one they know
		$mimeType = str_ends_with(strtolower($file->getName()), '.m4b') ? 'audio/mp4' : $this->mimeTypeDetector->detect($file->getName());
		return new RangedFileResponse($file, $range, $mimeType);
	}

	/**
	 * @throws NotFoundException
	 */
	private function remote(string $url, string $range, bool $live = false): RemoteMedia {
		if (filter_var($url, FILTER_VALIDATE_URL) === false) {
			throw new NotFoundException();
		}
		$headers = ['User-Agent' => self::USER_AGENT];
		if ($range !== '') {
			$headers['Range'] = $range;
		}
		return $live
			? new RemoteMedia($this->clientService, $this->logger, $url, $headers, ['Content-Type'], ['Cache-Control' => 'no-store', 'X-Accel-Buffering' => 'no'])
			: new RemoteMedia($this->clientService, $this->logger, $url, $headers);
	}

	/**
	 * @return array{id: int, type: string, with: string, name: string}
	 */
	private function shareJson(PlaylistShare $share): array {
		$with = $share->getShareWith();
		$name = $share->getShareType() === PlaylistShare::GROUP
			? ($this->groupManager->get($with)?->getDisplayName() ?? $with)
			: ($this->userManager->getDisplayName($with) ?? $with);
		return ['id' => $share->getId(), 'type' => $share->getShareType(), 'with' => $with, 'name' => $name];
	}
}
