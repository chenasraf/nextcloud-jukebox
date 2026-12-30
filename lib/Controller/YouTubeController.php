<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\Db\PlaylistItemMapper;
use OCA\Jukebox\Db\YouTubeChannel;
use OCA\Jukebox\Db\YouTubeChannelMapper;
use OCA\Jukebox\Db\YouTubeVideo;
use OCA\Jukebox\Db\YouTubeVideoMapper;
use OCA\Jukebox\Service\YouTube;
use OCA\Jukebox\Service\YouTubeChannels;
use OCA\Jukebox\Service\YouTubeException;
use OCA\Jukebox\Service\YouTubeNotifications;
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
 * @psalm-import-type JukeboxYouTubeChannel from \OCA\Jukebox\ResponseDefinitions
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
		private YouTubeChannelMapper $channelMapper,
		private YouTubeChannels $channels,
		private YouTubeNotifications $notifications,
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
	 * The YouTube channels the user follows
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{channels: list<JukeboxYouTubeChannel>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED, array{message: string}, array{}>
	 *
	 * 200: The channels, by name
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/youtube/channels')]
	public function channels(): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$found = $this->channelMapper->findAll($user->getUID());
		// The listener is looking at YouTube: its new-video notifications are seen
		foreach ($found as $channel) {
			if ($channel->getNotifyNewVideos()) {
				$this->notifications->dismiss($user->getUID(), $channel->getId());
			}
		}
		return new JSONResponse(['channels' => array_map(fn (YouTubeChannel $c) => $c->jsonSerialize(), $found)]);
	}

	/**
	 * Change a followed channel's settings
	 *
	 * @param int $id The channel's id in Jukebox
	 * @param bool|null $notifyNewVideos Send a notification when the channel publishes
	 * @return JSONResponse<Http::STATUS_OK, JukeboxYouTubeChannel, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: Saved; the channel as it is now
	 * 401: Not signed in
	 * 404: No such channel
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/youtube/channels/{id}', requirements: ['id' => '\d+'])]
	public function updateChannel(int $id, ?bool $notifyNewVideos = null): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$channel = $this->channelMapper->find($user->getUID(), $id);
		} catch (DoesNotExistException) {
			return new JSONResponse(['message' => 'Channel not found'], Http::STATUS_NOT_FOUND);
		}
		if ($notifyNewVideos !== null) {
			$channel->setNotifyNewVideos($notifyNewVideos);
			$this->channelMapper->update($channel);
		}
		return new JSONResponse($channel->jsonSerialize());
	}

	/**
	 * Follow a YouTube channel: its latest videos come in now, and new ones as
	 * they're published
	 *
	 * Following a channel the user already follows returns that one.
	 *
	 * @param string $url A channel link (@handle, /channel/, /c/ or /user/), its feed address, or a UC… channel id
	 * @return JSONResponse<Http::STATUS_OK, JukeboxYouTubeChannel, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_BAD_REQUEST, array{message: string}, array{}>
	 *
	 * 200: The channel
	 * 400: Not a channel link, or YouTube couldn't be read
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/youtube/channels')]
	public function follow(string $url): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$channel = $this->channels->follow($user->getUID(), $url);
		} catch (YouTubeException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
		return new JSONResponse($channel->jsonSerialize());
	}

	/**
	 * Check the user's channels for new videos now
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{added: int}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED, array{message: string}, array{}>
	 *
	 * 200: Checked; added is how many videos came in
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/youtube/channels/refresh')]
	public function refreshChannels(): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$added = 0;
		foreach ($this->channelMapper->findAll($user->getUID()) as $channel) {
			$added += $this->channels->refresh($channel);
		}
		return new JSONResponse(['added' => $added]);
	}

	/**
	 * Stop following a YouTube channel
	 *
	 * Its videos go too, except those in a playlist.
	 *
	 * @param int $id The channel's id in Jukebox
	 * @return JSONResponse<Http::STATUS_OK, array{}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: Unfollowed
	 * 401: Not signed in
	 * 404: No such channel
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/youtube/channels/{id}', requirements: ['id' => '\d+'])]
	public function unfollow(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$this->channels->unfollow($this->channelMapper->find($user->getUID(), $id));
		} catch (DoesNotExistException) {
			return new JSONResponse(['message' => 'Channel not found'], Http::STATUS_NOT_FOUND);
		}
		return new JSONResponse([]);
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
	#[ApiRoute(verb: 'GET', url: '/api/youtube/{id}', requirements: ['id' => '\d+'])]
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
	#[ApiRoute(verb: 'DELETE', url: '/api/youtube/{id}', requirements: ['id' => '\d+'])]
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
	 * 200: Saved; position is null once the video counts as watched (most of it seen)
	 * 401: Not signed in
	 * 404: No such video
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/youtube/{id}/progress', requirements: ['id' => '\d+'])]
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
		$finished = $length > 0 && (float)$position >= (float)$length * self::WATCHED_AT;
		$video->setPosition($finished ? null : max(0, $position));
		$video->setWatchedAt(time());
		$this->mapper->update($video);
		return new JSONResponse(['position' => $video->getPosition()]);
	}
}
