<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\ResponseDefinitions;
use OCA\Jukebox\Service\SearchService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * @psalm-import-type JukeboxSearchResult from ResponseDefinitions
 * @psalm-api The router calls the actions
 */
class SearchController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private SearchService $search,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Search the user's music, podcasts, audiobooks, videos and radio stations
	 *
	 * @param string $q What to look for; at least 2 characters
	 * @param string $types Comma-separated kinds to search (track, album, artist, podcast, episode, audiobook, video, radio); all when empty
	 * @param int $limit Most results per kind, up to 50
	 * @return JSONResponse<Http::STATUS_OK, array{results: list<JukeboxSearchResult>}, array{}>
	 *                                                                                           |JSONResponse<Http::STATUS_UNAUTHORIZED, array{error: string}, array{}>
	 *
	 * 200: Results, grouped by kind
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/search')]
	public function search(string $q = '', string $types = '', int $limit = 10): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		$kinds = array_values(array_filter(array_map('trim', explode(',', $types)), fn (string $t) => $t !== ''));
		return new JSONResponse([
			'results' => $this->search->search($user->getUID(), $q, $kinds, max(1, min(50, $limit))),
		]);
	}
}
