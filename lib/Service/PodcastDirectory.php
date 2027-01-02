<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\Controller\RadioController;
use OCA\Jukebox\Http\ResponseBody;
use OCP\Http\Client\IClientService;
use OCP\ICache;
use OCP\ICacheFactory;

/**
 * Podcasts from Apple's podcast directory, the one Jukebox searches when
 * someone looks for a podcast by name, topic or genre. It needs no key and
 * lists the feed address of nearly every public podcast.
 *
 * @psalm-type DirectoryPodcast = array{
 *   id: int,
 *   title: string,
 *   author: ?string,
 *   feed_url: string,
 *   image: ?string,
 *   genres: list<string>,
 *   episode_count: ?int,
 * }
 */
class PodcastDirectory {
	private const SEARCH_URL = 'https://itunes.apple.com/search';
	private const LOOKUP_URL = 'https://itunes.apple.com/lookup';
	private const CHART_URL = 'https://itunes.apple.com/%s/rss/toppodcasts/limit=%d%s/json';
	private const TIMEOUT_SECONDS = 15;
	private const RESULT_LIMIT = 50;
	/** Searches repeat as people type and charts shift over days */
	private const SEARCH_CACHE_SECONDS = 900;
	private const CHART_CACHE_SECONDS = 3600;

	/**
	 * Apple's top-level podcast genres. Genre filters accept only these.
	 */
	public const GENRES = [
		1301, // Arts
		1321, // Business
		1303, // Comedy
		1304, // Education
		1483, // Fiction
		1511, // Government
		1512, // Health & Fitness
		1487, // History
		1305, // Kids & Family
		1502, // Leisure
		1310, // Music
		1489, // News
		1314, // Religion & Spirituality
		1533, // Science
		1324, // Society & Culture
		1545, // Sports
		1318, // Technology
		1488, // True Crime
		1309, // TV & Film
	];

	private ICache $cache;

	public function __construct(
		private IClientService $clientService,
		ICacheFactory $cacheFactory,
	) {
		$this->cache = $cacheFactory->createDistributed('jukebox-podcast-directory');
	}

	/**
	 * Podcasts whose name, author or description match the words
	 *
	 * @param string $country ISO 3166 code of the store to search, such as "US"
	 * @return list<DirectoryPodcast>
	 * @throws \Throwable When the directory can't be reached or answers nonsense
	 */
	public function search(string $term, ?int $genre = null, string $country = 'US'): array {
		$query = [
			'media' => 'podcast',
			'entity' => 'podcast',
			'term' => trim($term),
			'country' => $country,
			'limit' => self::RESULT_LIMIT,
		];
		if ($genre !== null) {
			$query['genreId'] = $genre;
		}
		return $this->cached(
			'search-' . hash('xxh128', json_encode($query, JSON_THROW_ON_ERROR)),
			self::SEARCH_CACHE_SECONDS,
			fn (): array => $this->podcastsAt(self::SEARCH_URL . '?' . http_build_query($query)),
		);
	}

	/**
	 * The most popular podcasts, overall or in one genre
	 *
	 * @return list<DirectoryPodcast>
	 * @throws \Throwable When the directory can't be reached or answers nonsense
	 */
	public function top(?int $genre = null, string $country = 'US'): array {
		$url = sprintf(
			self::CHART_URL,
			strtolower($country),
			self::RESULT_LIMIT,
			$genre !== null ? '/genre=' . $genre : '',
		);
		return $this->cached(
			'top-' . hash('xxh128', $url),
			self::CHART_CACHE_SECONDS,
			function () use ($url, $country): array {
				// The chart names podcasts without their feeds; a lookup adds them
				$ids = self::chartIds($this->json($url));
				if ($ids === []) {
					return [];
				}
				$byId = [];
				foreach ($this->podcastsAt(self::LOOKUP_URL . '?' . http_build_query([
					'id' => implode(',', $ids),
					'entity' => 'podcast',
					'country' => $country,
				])) as $podcast) {
					$byId[$podcast['id']] = $podcast;
				}
				// In chart order, leaving out those without a public feed
				return array_values(array_filter(array_map(fn (int $id) => $byId[$id] ?? null, $ids)));
			},
		);
	}

	/**
	 * The feed address of the podcast with this Apple Podcasts ID, or null when
	 * Apple lists the podcast without one (it plays only in Apple's app) or
	 * doesn't know the ID
	 *
	 * @throws \Throwable When the directory can't be reached or answers nonsense
	 */
	public function feedUrl(int $id): ?string {
		$podcasts = $this->podcastsAt(self::LOOKUP_URL . '?' . http_build_query(['id' => $id, 'entity' => 'podcast']));
		return $podcasts[0]['feed_url'] ?? null;
	}

	/**
	 * A directory entry as Jukebox shows it, or null for one with no feed
	 * (Apple lists podcasts only its own app can play)
	 *
	 * @param array<array-key, mixed> $item
	 * @return DirectoryPodcast|null
	 */
	public static function toPodcast(array $item): ?array {
		$feed = $item['feedUrl'] ?? null;
		$id = $item['collectionId'] ?? null;
		$title = $item['collectionName'] ?? null;
		if (!is_string($feed) || $feed === '' || !is_int($id) || !is_string($title)) {
			return null;
		}
		// Covers show as small thumbnails, which the 100px size serves best
		/** @var mixed $image */
		$image = $item['artworkUrl100'] ?? $item['artworkUrl600'] ?? null;
		$genres = is_array($item['genres'] ?? null) ? $item['genres'] : [];
		return [
			'id' => $id,
			'title' => $title,
			'author' => is_string($item['artistName'] ?? null) ? $item['artistName'] : null,
			'feed_url' => $feed,
			'image' => is_string($image) ? $image : null,
			// "Podcasts" is on every entry and says nothing
			'genres' => array_values(array_filter($genres, fn (mixed $g) => is_string($g) && $g !== 'Podcasts')),
			'episode_count' => is_int($item['trackCount'] ?? null) ? $item['trackCount'] : null,
		];
	}

	/**
	 * @param array<array-key, mixed> $chart
	 * @return list<int>
	 */
	private static function chartIds(array $chart): array {
		$entries = $chart['feed']['entry'] ?? [];
		if (!is_array($entries)) {
			return [];
		}
		// A chart of one is a lone entry, not a list
		if (isset($entries['id'])) {
			$entries = [$entries];
		}
		$ids = [];
		/** @var mixed $entry */
		foreach ($entries as $entry) {
			/** @var mixed $id */
			$id = is_array($entry) && is_array($entry['id'] ?? null) && is_array($entry['id']['attributes'] ?? null)
				? ($entry['id']['attributes']['im:id'] ?? null)
				: null;
			if (is_string($id) && preg_match('/^\d+$/', $id) === 1) {
				$ids[] = (int)$id;
			}
		}
		return $ids;
	}

	/**
	 * @return list<DirectoryPodcast>
	 */
	private function podcastsAt(string $url): array {
		$results = $this->json($url)['results'] ?? [];
		if (!is_array($results)) {
			return [];
		}
		$podcasts = [];
		/** @var mixed $item */
		foreach ($results as $item) {
			$podcast = is_array($item) ? self::toPodcast($item) : null;
			if ($podcast !== null) {
				$podcasts[] = $podcast;
			}
		}
		return $podcasts;
	}

	/**
	 * @return array<array-key, mixed>
	 */
	private function json(string $url): array {
		$response = $this->clientService->newClient()->get($url, [
			'timeout' => self::TIMEOUT_SECONDS,
			'headers' => ['User-Agent' => RadioController::USER_AGENT, 'Accept' => 'application/json'],
		]);
		/** @var mixed $data */
		$data = json_decode(ResponseBody::text($response), true, 512, JSON_THROW_ON_ERROR);
		return is_array($data) ? $data : [];
	}

	/**
	 * @param callable(): list<DirectoryPodcast> $load
	 * @return list<DirectoryPodcast>
	 */
	private function cached(string $key, int $ttl, callable $load): array {
		/** @var mixed $hit */
		$hit = $this->cache->get($key);
		if (is_array($hit)) {
			/** @var list<DirectoryPodcast> $hit */
			return $hit;
		}
		$podcasts = $load();
		$this->cache->set($key, $podcasts, $ttl);
		return $podcasts;
	}
}
