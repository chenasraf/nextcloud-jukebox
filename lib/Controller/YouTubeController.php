<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\Db\PlaylistItemMapper;
use OCA\Jukebox\Db\YouTubeVideo;
use OCA\Jukebox\Db\YouTubeVideoMapper;
use OCA\Jukebox\Service\YouTube;
use OCA\Jukebox\Service\YouTubeException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * @psalm-import-type JukeboxYouTubeVideo from \OCA\Jukebox\ResponseDefinitions
 * @psalm-api The router calls the actions
 */
class YouTubeController extends OCSController {
	/** Watched this far, a video counts as finished: the end screen needn't play out */
	private const WATCHED_AT = 0.92;

	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private YouTubeVideoMapper $mapper,
		private YouTube $youTube,
		private PlaylistItemMapper $playlistItems,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * The YouTube videos the user added, the most recent first
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{videos: list<JukeboxYouTubeVideo>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED, array{message: string}, array{}>
	 *
	 * 200: The videos
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/youtube')]
	public function index(): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$videos = array_map(fn (YouTubeVideo $v) => $v->jsonSerialize(), $this->mapper->findAll($user->getUID()));
		return new JSONResponse(['videos' => $videos]);
	}

	/**
	 * Add a YouTube video by its link
	 *
	 * Adding a video the user already has returns that one.
	 *
	 * @param string $url A YouTube watch, youtu.be, shorts, live or embed link, or a video id
	 * @return JSONResponse<Http::STATUS_OK, JukeboxYouTubeVideo, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_BAD_REQUEST, array{message: string}, array{}>
	 *
	 * 200: The video
	 * 400: Not a YouTube video link, or the video can't be played outside YouTube
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/youtube')]
	public function create(string $url): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$video = $this->youTube->add($user->getUID(), $url);
		} catch (YouTubeException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
		return new JSONResponse($video->jsonSerialize());
	}

	/**
	 * One YouTube video
	 *
	 * @param int $id The video's id in Jukebox
	 * @return JSONResponse<Http::STATUS_OK, JukeboxYouTubeVideo, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: The video
	 * 401: Not signed in
	 * 404: No such video
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/youtube/{id}')]
	public function show(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			return new JSONResponse($this->mapper->find($user->getUID(), $id)->jsonSerialize());
		} catch (DoesNotExistException) {
			return new JSONResponse(['message' => 'Video not found'], Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Remove a YouTube video from Jukebox and from the playlists it's in
	 *
	 * @param int $id The video's id in Jukebox
	 * @return JSONResponse<Http::STATUS_OK, array{}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: Removed
	 * 401: Not signed in
	 * 404: No such video
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/youtube/{id}')]
	public function destroy(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$this->mapper->delete($this->mapper->find($user->getUID(), $id));
			$this->playlistItems->deleteMedia('youtube', (string)$id);
		} catch (DoesNotExistException) {
			return new JSONResponse(['message' => 'Video not found'], Http::STATUS_NOT_FOUND);
		}
		return new JSONResponse([]);
	}

	/**
	 * Remember where the viewer is in a YouTube video
	 *
	 * A position near the end counts as watched: the video starts from the
	 * beginning next time.
	 *
	 * @param int $id The video's id in Jukebox
	 * @param int $position Seconds into the video; 0 to start over
	 * @param int|null $duration The video's length in seconds, as the player reports it
	 * @return JSONResponse<Http::STATUS_OK, array{position: ?int}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: Saved; position is null when the video counts as watched
	 * 401: Not signed in
	 * 404: No such video
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/youtube/{id}/progress')]
	public function saveProgress(int $id, int $position, ?int $duration = null): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$video = $this->mapper->find($user->getUID(), $id);
		} catch (DoesNotExistException) {
			return new JSONResponse(['message' => 'Video not found'], Http::STATUS_NOT_FOUND);
		}
		if ($duration !== null && $duration > 0) {
			$video->setDuration($duration);
		}
		$length = (int)$video->getDuration();
		$finished = $position <= 0 || ($length > 0 && (float)$position >= (float)$length * self::WATCHED_AT);
		$video->setPosition($finished ? null : $position);
		$video->setWatchedAt(time());
		$this->mapper->update($video);
		return new JSONResponse(['position' => $video->getPosition()]);
	}
}
