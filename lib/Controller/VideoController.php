<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\Db\Video;
use OCA\Jukebox\Db\VideoMapper;
use OCA\Jukebox\Http\PathSlug;
use OCA\Jukebox\Http\RangedFileResponse;
use OCA\Jukebox\Service\Subtitles;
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
use OCP\Files\File;
use OCP\Files\IMimeTypeDetector;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IPreview;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * @psalm-api The router calls the actions
 */
class VideoController extends OCSController {
	/** Watched this far, a video counts as finished: the credits needn't play out */
	private const WATCHED_AT = 0.92;

	/**
	 * Browsers decide playability from the MIME type, and Nextcloud's detection
	 * is too generic for some containers.
	 */
	private const MIME_OVERRIDES = [
		'mp4' => 'video/mp4',
		'webm' => 'video/webm',
		'ogg' => 'video/ogg',
		'ogv' => 'video/ogg',
		// Matroska is a superset of WebM; browsers play most MKV files when told it is WebM
		'mkv' => 'video/webm',
		'avi' => 'video/x-msvideo',
		'mov' => 'video/quicktime',
	];

	/**
	 * Video constructor.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private LoggerInterface $logger,
		private VideoMapper $videoMapper,
		private IUserSession $userSession,
		private IRootFolder $rootFolder,
		private IPreview $preview,
		private IMimeTypeDetector $mimeTypeDetector,
		private IURLGenerator $urlGenerator,
		private Subtitles $subtitles,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * List all videos for the current user
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{videos: list<array<string, mixed>>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED, array{message: string}, array{}>
	 *
	 * 200: List of videos for current user
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/video')]
	public function index(): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$videos = $this->videoMapper->findByUserId($user->getUID());
		return new JSONResponse(['videos' => array_values(array_map(fn (Video $v) => $this->videoJson($v), $videos))]);
	}

	/**
	 * A show's episodes, in season and episode order
	 *
	 * @param string $slug The show's name as a URL-safe base64 slug
	 * @return JSONResponse<Http::STATUS_OK, array{series: string, videos: list<array<string, mixed>>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: The show's episodes
	 * 400: The slug isn't valid
	 * 401: Not signed in
	 * 404: No videos of that show
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/video/series/{slug}')]
	public function series(string $slug): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$name = PathSlug::decode($slug);
		if ($name === false) {
			return new JSONResponse(['message' => 'Invalid show'], Http::STATUS_BAD_REQUEST);
		}
		$videos = $this->videoMapper->findBySeries($user->getUID(), $name);
		if ($videos === []) {
			return new JSONResponse(['message' => 'Show not found'], Http::STATUS_NOT_FOUND);
		}
		return new JSONResponse(['series' => $name, 'videos' => array_map(fn (Video $v) => $this->videoJson($v), $videos)]);
	}

	/**
	 * Subtitle files next to the video
	 *
	 * @param int $id Video ID
	 * @return JSONResponse<Http::STATUS_OK, array{subtitles: list<array{label: string, language: ?string, url: string}>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: The subtitle tracks, each served as WebVTT at its url
	 * 401: Not signed in
	 * 404: Video not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/video/{id}/subtitles')]
	public function subtitles(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$video = $this->videoMapper->find($user->getUID(), (string)$id);
		} catch (DoesNotExistException) {
			return new JSONResponse(['message' => 'Video not found'], Http::STATUS_NOT_FOUND);
		}
		$tracks = [];
		foreach ($this->subtitles->forVideo($video->getPath()) as $index => $subtitle) {
			$tracks[] = [
				'label' => $subtitle['label'],
				'language' => $subtitle['language'],
				'url' => $this->urlGenerator->linkToOCSRouteAbsolute('jukebox.video.subtitle', ['id' => $id, 'index' => $index])
					. '?v=' . $subtitle['file']->getMTime(),
			];
		}
		return new JSONResponse(['subtitles' => $tracks]);
	}

	/**
	 * One of the video's subtitle files, as WebVTT
	 *
	 * @param int $id Video ID
	 * @param int $index The track's place in the subtitle list
	 * @return DataDisplayResponse<Http::STATUS_OK, array{Content-Type: string}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: The subtitles
	 * 401: Not signed in
	 * 404: No such video or subtitle track
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/video/{id}/subtitles/{index}')]
	public function subtitle(int $id, int $index): DataDisplayResponse|JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$video = $this->videoMapper->find($user->getUID(), (string)$id);
		} catch (DoesNotExistException) {
			return new JSONResponse(['message' => 'Video not found'], Http::STATUS_NOT_FOUND);
		}
		$subtitle = $this->subtitles->forVideo($video->getPath())[$index] ?? null;
		if ($subtitle === null) {
			return new JSONResponse(['message' => 'Subtitles not found'], Http::STATUS_NOT_FOUND);
		}
		$file = $subtitle['file'];
		$vtt = Subtitles::toWebVtt($file->getContent(), pathinfo($file->getName(), PATHINFO_EXTENSION));
		$response = new DataDisplayResponse($vtt, Http::STATUS_OK, ['Content-Type' => 'text/vtt; charset=utf-8']);
		// The address carries the file's modification time
		$response->cacheFor(7 * 24 * 3600, false, true);
		return $response;
	}

	/**
	 * Remember where the viewer is in a video
	 *
	 * A position near the end counts as watched: the video leaves "Continue
	 * watching" and starts from the beginning next time.
	 *
	 * @param int $id Video ID
	 * @param int $position Seconds into the video; 0 to start over
	 * @return JSONResponse<Http::STATUS_OK, array{position: ?int}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: Saved; position is null when the video counts as watched
	 * 401: Not signed in
	 * 404: Video not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/video/{id}/progress')]
	public function saveProgress(int $id, int $position): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$video = $this->videoMapper->find($user->getUID(), (string)$id);
		} catch (DoesNotExistException) {
			return new JSONResponse(['message' => 'Video not found'], Http::STATUS_NOT_FOUND);
		}
		$duration = (int)$video->getDuration();
		$finished = $position <= 0 || ($duration > 0 && (float)$position >= (float)$duration * self::WATCHED_AT);
		$video->setPosition($finished ? null : $position);
		$video->setWatchedAt(time());
		$this->videoMapper->update($video);
		return new JSONResponse(['position' => $video->getPosition()]);
	}

	/**
	 * Videos started and not finished, the most recently watched first
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{videos: list<array<string, mixed>>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED, array{message: string}, array{}>
	 *
	 * 200: Up to 12 videos to pick up again
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/video/continue')]
	public function continueWatching(): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$videos = $this->videoMapper->findInProgress($user->getUID(), 12);
		return new JSONResponse(['videos' => array_map(fn (Video $v) => $this->videoJson($v), $videos)]);
	}

	/**
	 * Get a single video by ID
	 *
	 * @param int $id Video ID
	 *
	 * @return JSONResponse<Http::STATUS_OK, array<string, mixed>, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: Video details
	 * 401: Not signed in
	 * 404: Video not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/video/{id}')]
	public function show(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$video = $this->videoMapper->find($user->getUID(), (string)$id);
			return new JSONResponse($this->videoJson($video));
		} catch (DoesNotExistException) {
			return new JSONResponse(['message' => 'Video not found'], Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Stream a video file for playback with range request support
	 *
	 * @param int $id Video ID
	 *
	 * @return StreamResponse<Http::STATUS_OK|Http::STATUS_PARTIAL_CONTENT|Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE, array{}>
	 *                                                                                                                          | JSONResponse<Http::STATUS_UNAUTHORIZED, array{message: string}, array{}>
	 *                                                                                                                          | JSONResponse<Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: Whole file returned
	 * 206: Requested byte range returned
	 * 401: User not authenticated
	 * 404: Video not found
	 * 416: Requested byte range is outside the file
	 *
	 * @psalm-suppress UndefinedAttributeClass RequestHeader is from Nextcloud 32; older servers ignore it
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequestHeader(name: 'range', description: 'The part of the file to send, to seek or pick up where playback stopped')]
	#[ApiRoute(verb: 'GET', url: '/api/video/{id}/stream')]
	public function streamVideo(int $id): StreamResponse|JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$video = $this->videoMapper->find($user->getUID(), (string)$id);

			$file = $this->rootFolder->get($video->getPath());

			if (!($file instanceof File)) {
				$this->logger->error('Video file not found: ' . $video->getPath());
				throw new NotFoundException();
			}

			$extension = strtolower(pathinfo($file->getName(), PATHINFO_EXTENSION));
			$mimeType = self::MIME_OVERRIDES[$extension] ?? $file->getMimeType();

			return new RangedFileResponse($file, $this->request->getHeader('range'), $mimeType);
		} catch (DoesNotExistException|NotFoundException $e) {
			$this->logger->error('Video file not found for ID: ' . $id, ['exception' => $e]);
			return new JSONResponse(['message' => 'Video not found'], Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Get a video's poster: its embedded cover art, else a frame Nextcloud's
	 * previews make of the file
	 *
	 * @param int $id Video ID
	 *
	 * @return DataDisplayResponse<Http::STATUS_OK, array{Content-Type: string}>|FileDisplayResponse<Http::STATUS_OK, array{Content-Type: string}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: The poster image
	 * 401: User not authenticated
	 * 404: Video not found, or it has no poster
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/video/{id}/poster')]
	public function poster(int $id): DataDisplayResponse|FileDisplayResponse|JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$video = $this->videoMapper->find($user->getUID(), (string)$id);
		} catch (DoesNotExistException) {
			return new JSONResponse(['message' => 'Video not found'], Http::STATUS_NOT_FOUND);
		}

		$art = $video->getThumbnail();
		if ($art !== null && $art !== '') {
			$response = new DataDisplayResponse($art, Http::STATUS_OK, ['Content-Type' => self::imageMime($art)]);
		} else {
			try {
				$file = $this->rootFolder->get($video->getPath());
				if (!($file instanceof File) || !$this->preview->isAvailable($file)) {
					return new JSONResponse(['message' => 'No poster'], Http::STATUS_NOT_FOUND);
				}
				$image = $this->preview->getPreview($file, 640, 360);
			} catch (NotFoundException) {
				return new JSONResponse(['message' => 'No poster'], Http::STATUS_NOT_FOUND);
			}
			$response = new FileDisplayResponse($image, Http::STATUS_OK, ['Content-Type' => $image->getMimeType()]);
		}
		// The URL carries a version of the poster, so a changed one gets a new URL
		$response->cacheFor(7 * 24 * 3600, false, true);
		return $response;
	}

	/**
	 * A video as the API returns it: the poster as a URL (null when there's
	 * none to show), not the image data
	 *
	 * @return array<string, mixed>
	 */
	private function videoJson(Video $video): array {
		/** @var array<string, mixed> $json */
		$json = $video->jsonSerialize();
		$json['thumbnail'] = $this->posterUrl($video);
		return $json;
	}

	private function posterUrl(Video $video): ?string {
		$art = $video->getThumbnail();
		if ($art !== null && $art !== '') {
			$version = substr(hash('xxh128', $art), 0, 12);
		} elseif ($this->preview->isMimeSupported($this->mimeTypeDetector->detectPath($video->getPath()))) {
			$version = (string)$video->getMtime();
		} else {
			return null;
		}
		return $this->urlGenerator->linkToOCSRouteAbsolute('jukebox.video.poster', ['id' => $video->getId()])
			. '?v=' . $version;
	}

	private static function imageMime(string $bytes): string {
		if (str_starts_with($bytes, "\x89PNG")) {
			return 'image/png';
		}
		if (str_starts_with($bytes, 'GIF')) {
			return 'image/gif';
		}
		if (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
			return 'image/webp';
		}
		return 'image/jpeg';
	}
}
