<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\Service\StreamLinkSigner;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\StreamResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Server;

/**
 * Stream links for players that fetch media without the app's session, such
 * as a Chromecast: the app asks for a signed link to one item, and the player
 * streams it from here, range requests and all, until the link expires
 */
class StreamLinkController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private IUserManager $userManager,
		private IURLGenerator $urlGenerator,
		private StreamLinkSigner $signer,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * A signed link that streams one item without signing in, until it expires
	 *
	 * @param string $kind "track", "podcast" (an episode), "audiobook" (one file of a book), "video" or "radio"
	 * @param string $item The track, episode or video id; "bookId:fileIndex" for an audiobook file; the station's UUID for radio
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{url: string, expires: int}, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED, array{error: string}, array{}>
	 *
	 * 200: Link created
	 * 400: Unknown kind, or an item that isn't one of that kind
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/stream-links')]
	public function create(string $kind, string $item): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		if (self::target($kind, $item) === null) {
			return new JSONResponse(['error' => 'Unknown item'], Http::STATUS_BAD_REQUEST);
		}
		$signed = $this->signer->sign($user->getUID(), $kind, $item);
		$url = $this->urlGenerator->getAbsoluteURL(
			'/ocs/v2.php/apps/jukebox/api/stream-links/' . $signed['token'],
		);
		return new JSONResponse(['url' => $url, 'expires' => $signed['expires']]);
	}

	/**
	 * Stream the item a signed link names, as its owner would
	 *
	 * @param string $token The link's signed token
	 *
	 * @return StreamResponse<Http::STATUS_OK|Http::STATUS_PARTIAL_CONTENT|Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND|Http::STATUS_FORBIDDEN|Http::STATUS_INTERNAL_SERVER_ERROR|Http::STATUS_BAD_GATEWAY|Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE, array{message: string}, array{}>
	 *
	 * 200: Full content stream returned
	 * 206: Partial content stream returned
	 * 400: The item can't be streamed, such as an episode with no media address
	 * 401: The link is malformed, tampered with or expired
	 * 403: The item's file can't be read
	 * 404: The item no longer exists
	 * 416: The requested range is outside the file
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: 'jukebox_stream_link')]
	#[ApiRoute(verb: 'GET', url: '/api/stream-links/{token}')]
	public function stream(string $token): StreamResponse|JSONResponse {
		$link = $this->signer->verify($token);
		$user = $link !== null ? $this->userManager->get($link['userId']) : null;
		$target = $link !== null ? self::target($link['kind'], $link['item']) : null;
		if ($link === null || $user === null || !$user->isEnabled() || $target === null) {
			$response = new JSONResponse(['message' => 'Invalid or expired link'], Http::STATUS_UNAUTHORIZED);
			$response->throttle(['action' => 'jukebox_stream_link']);
			return $response;
		}

		// The owner is the request's user for this one request only: nothing signs in
		$this->userSession->setVolatileActiveUser($user);
		try {
			[$kind, $id, $index] = $target;
			// The same streaming each kind's own endpoint does, ranges and access checks included;
			// only the one that's needed is built
			/** @psalm-suppress InvalidReturnStatement Each stream method answers one of the types above */
			return match ($kind) {
				'track' => Server::get(MusicController::class)->streamTrack((int)$id),
				'podcast' => Server::get(PodcastController::class)->streamEpisode((int)$id),
				'audiobook' => Server::get(AudiobookController::class)->streamFile((int)$id, $index),
				'video' => Server::get(VideoController::class)->streamVideo((int)$id),
				default => Server::get(RadioController::class)->streamByUuid($id),
			};
		} finally {
			$this->userSession->setVolatileActiveUser(null);
		}
	}

	/**
	 * What a link names, checked for its shape
	 *
	 * @return array{0: string, 1: string, 2: int}|null The kind, the item and, for an audiobook, the file's index
	 */
	private static function target(string $kind, string $item): ?array {
		return match ($kind) {
			'track', 'podcast', 'video' => preg_match('/^\d+$/', $item) === 1 ? [$kind, $item, 0] : null,
			'audiobook' => preg_match('/^(\d+):(\d+)$/', $item, $m) === 1 ? [$kind, $m[1], (int)$m[2]] : null,
			'radio' => preg_match('/^[0-9a-f-]{36}$/i', $item) === 1 ? [$kind, $item, 0] : null,
			default => null,
		};
	}
}
