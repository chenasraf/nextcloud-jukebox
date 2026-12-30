<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\Service\AudiobookScannerService;
use OCA\Jukebox\Service\MusicScannerService;
use OCA\Jukebox\Service\ScanProgress;
use OCA\Jukebox\Service\VideoScannerService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * @psalm-api The router calls the actions
 */
class LibraryController extends OCSController {
	private const KINDS = 'music|videos|audiobooks';

	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private ScanProgress $progress,
		private MusicScannerService $music,
		private VideoScannerService $videos,
		private AudiobookScannerService $audiobooks,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Whether one of the current user's libraries is being scanned
	 *
	 * @param string $kind The library: music, videos or audiobooks
	 * @return JSONResponse<Http::STATUS_OK, array{running: bool}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED, array{message: string}, array{}>
	 *
	 * 200: Whether a scan of that library is running
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/library/{kind}/scan', requirements: ['kind' => self::KINDS])]
	public function scanStatus(string $kind): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse(['running' => $this->progress->isRunning($user->getUID(), $kind)]);
	}

	/**
	 * Scan one of the current user's libraries for new, changed and removed files
	 *
	 * Answers once the scan is over. What it finds is saved as it goes, so the
	 * library's listing grows while this request is still open.
	 *
	 * @param string $kind The library: music, videos or audiobooks
	 * @return JSONResponse<Http::STATUS_OK, array{running: bool}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED, array{message: string}, array{}>
	 *
	 * 200: The scan is over, or `running` is true because another scan of that library was already under way
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/library/{kind}/scan', requirements: ['kind' => self::KINDS])]
	public function scan(string $kind): JSONResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$uid = $user->getUID();

		if ($this->progress->isRunning($uid, $kind)) {
			return new JSONResponse(['running' => true]);
		}

		// A large library takes longer than a browser or proxy keeps the request open
		ignore_user_abort(true);
		set_time_limit(0);

		match ($kind) {
			ScanProgress::VIDEOS => $this->videos->scanUserByUID($uid),
			ScanProgress::AUDIOBOOKS => $this->audiobooks->scanUserByUID($uid),
			default => $this->music->scanUserByUID($uid),
		};

		return new JSONResponse(['running' => false]);
	}
}
