<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\Db\PodcastSubscriptionMapper;
use OCA\Jukebox\ResponseDefinitions;
use OCA\Jukebox\Service\PodcastDirectory;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use Psr\Log\LoggerInterface;

/**
 * Finding podcasts to subscribe to without knowing their feed address
 *
 * @psalm-import-type JukeboxDirectoryPodcast from ResponseDefinitions
 * @psalm-import-type DirectoryPodcast from PodcastDirectory
 * @psalm-api The router calls the actions
 */
class PodcastDirectoryController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private PodcastDirectory $directory,
		private PodcastSubscriptionMapper $subMapper,
		private IUserSession $userSession,
		private IFactory $l10nFactory,
		private LoggerInterface $logger,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Search the podcast directory by name, topic or author
	 *
	 * @param string $term Words to look for
	 * @param int|null $genre Limit the results to one of Apple's podcast genre IDs, such as 1318 for Technology
	 * @return JSONResponse<Http::STATUS_OK, array{podcasts: list<JukeboxDirectoryPodcast>}, array{}>
	 *                                                                                                |JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_BAD_GATEWAY|Http::STATUS_UNAUTHORIZED, array{error: string}, array{}>
	 *
	 * 200: Matching podcasts, most relevant first
	 * 400: No search words, or an unknown genre
	 * 401: Not signed in
	 * 502: The directory couldn't be reached
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/podcasts/directory/search')]
	public function search(string $term, ?int $genre = null): JSONResponse {
		$userId = $this->userSession->getUser()?->getUID();
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		if (trim($term) === '') {
			return new JSONResponse(['error' => 'Nothing to search for'], Http::STATUS_BAD_REQUEST);
		}
		if ($genre !== null && !in_array($genre, PodcastDirectory::GENRES, true)) {
			return new JSONResponse(['error' => 'Unknown genre'], Http::STATUS_BAD_REQUEST);
		}
		try {
			$podcasts = $this->directory->search($term, $genre, $this->country());
		} catch (\Throwable $e) {
			$this->logger->warning('Podcast directory search failed', ['term' => $term, 'exception' => $e]);
			return new JSONResponse(['error' => 'The podcast directory couldn’t be reached'], Http::STATUS_BAD_GATEWAY);
		}
		return new JSONResponse(['podcasts' => $this->withSubscribed($userId, $podcasts)]);
	}

	/**
	 * The most popular podcasts, overall or in one genre
	 *
	 * @param int|null $genre One of Apple's podcast genre IDs, such as 1318 for Technology
	 * @return JSONResponse<Http::STATUS_OK, array{podcasts: list<JukeboxDirectoryPodcast>}, array{}>
	 *                                                                                                |JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_BAD_GATEWAY|Http::STATUS_UNAUTHORIZED, array{error: string}, array{}>
	 *
	 * 200: The podcasts, most popular first
	 * 400: An unknown genre
	 * 401: Not signed in
	 * 502: The directory couldn't be reached
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/podcasts/directory/top')]
	public function top(?int $genre = null): JSONResponse {
		$userId = $this->userSession->getUser()?->getUID();
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		if ($genre !== null && !in_array($genre, PodcastDirectory::GENRES, true)) {
			return new JSONResponse(['error' => 'Unknown genre'], Http::STATUS_BAD_REQUEST);
		}
		try {
			$podcasts = $this->directory->top($genre, $this->country());
		} catch (\Throwable $e) {
			$this->logger->warning('Podcast directory chart failed', ['genre' => $genre, 'exception' => $e]);
			return new JSONResponse(['error' => 'The podcast directory couldn’t be reached'], Http::STATUS_BAD_GATEWAY);
		}
		return new JSONResponse(['podcasts' => $this->withSubscribed($userId, $podcasts)]);
	}

	/**
	 * The store to search is the user's country, from their locale, so local
	 * podcasts rank as people there would expect
	 */
	private function country(): string {
		return RadioController::countryOf($this->l10nFactory->findLocale()) ?? 'US';
	}

	/**
	 * @param list<DirectoryPodcast> $podcasts
	 * @return list<JukeboxDirectoryPodcast>
	 */
	private function withSubscribed(string $userId, array $podcasts): array {
		$feeds = [];
		foreach ($this->subMapper->findAllBySubscribed($userId, true) as $sub) {
			$feeds[self::feedKey((string)$sub->getUrl())] = true;
		}
		return array_map(
			fn (array $p): array => $p + ['subscribed' => isset($feeds[self::feedKey($p['feed_url'])])],
			$podcasts,
		);
	}

	/**
	 * Feed addresses compared loosely: the directory and the subscription may
	 * differ in scheme or a trailing slash
	 */
	private static function feedKey(string $url): string {
		return rtrim((string)preg_replace('#^https?://#i', '', strtolower(trim($url))), '/');
	}
}
