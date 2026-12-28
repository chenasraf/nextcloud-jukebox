<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\Db\PodcastEpisode;
use OCA\Jukebox\Db\PodcastEpisodeMapper;
use OCP\Http\Client\IClientService;
use Psr\Log\LoggerInterface;

/**
 * An episode's chapters: from a Podcasting 2.0 chapters file the feed links
 * to (fetched once, then kept with the episode), or listed in the feed itself
 * as Podlove Simple Chapters.
 *
 * @psalm-type Chapter = array{start: float, title: string, image: ?string, url: ?string}
 */
class PodcastChapters {
	private const MAX_CHAPTERS = 500;
	private const MAX_FILE_BYTES = 1024 * 1024;
	public const MAX_IMAGE_BYTES = 5 * 1024 * 1024;
	public const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

	public function __construct(
		private PodcastEpisodeMapper $episodes,
		private IClientService $clientService,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @return list<Chapter> Empty when the episode has none, or they can't be read
	 */
	public function forEpisode(PodcastEpisode $episode): array {
		$cached = $episode->getChapters();
		if ($cached !== null) {
			/** @var mixed $decoded */
			$decoded = json_decode($cached, true);
			return is_array($decoded) ? self::normalize($decoded) : [];
		}
		$url = $episode->getChaptersUrl();
		if ($url === null || !in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
			return [];
		}

		try {
			$response = $this->clientService->newClient()->get($url, ['timeout' => 10, 'headers' => ['Accept' => 'application/json+chapters, application/json']]);
			$body = $response->getBody();
			$text = is_resource($body) ? stream_get_contents($body, self::MAX_FILE_BYTES + 1) : (string)$body;
		} catch (\Throwable $e) {
			// Not kept: the server may answer next time
			$this->logger->info('Couldn’t fetch podcast chapters: ' . $e->getMessage(), ['episodeId' => $episode->getId()]);
			return [];
		}
		$chapters = [];
		if (is_string($text) && strlen($text) <= self::MAX_FILE_BYTES) {
			/** @var mixed $decoded */
			$decoded = json_decode($text, true);
			if (is_array($decoded) && is_array($decoded['chapters'] ?? null)) {
				$chapters = self::normalize(array_values(array_filter(
					$decoded['chapters'],
					// toc: false marks a chapter that only changes the artwork
					fn ($c) => is_array($c) && ($c['toc'] ?? true) !== false,
				)), 'startTime', 'img');
			}
		}
		// Kept even when empty, so a broken file isn't fetched on every visit
		$episode->setChapters((string)json_encode($chapters));
		$this->episodes->update($episode);
		return $chapters;
	}

	/**
	 * Chapters in a feed's Podlove Simple Chapters (`<psc:chapter start="00:01:02.5" title="…"/>`)
	 *
	 * @param list<array<string, string>> $attributes Each chapter's attributes
	 * @return list<Chapter>
	 */
	public static function fromSimpleChapters(array $attributes): array {
		$chapters = [];
		foreach ($attributes as $chapter) {
			$start = self::timestamp($chapter['start'] ?? '');
			if ($start === null) {
				continue;
			}
			$chapters[] = [
				'start' => $start,
				'title' => $chapter['title'] ?? '',
				'img' => $chapter['image'] ?? null,
				'url' => $chapter['href'] ?? null,
			];
		}
		return self::normalize($chapters, 'start', 'img');
	}

	/**
	 * @param array<array-key, mixed> $chapters
	 * @return list<Chapter> Sorted by start
	 */
	public static function normalize(array $chapters, string $startKey = 'start', string $imageKey = 'image'): array {
		$out = [];
		foreach ($chapters as $chapter) {
			if (!is_array($chapter) || !is_numeric($chapter[$startKey] ?? null)) {
				continue;
			}
			$out[] = [
				'start' => max(0.0, (float)$chapter[$startKey]),
				'title' => is_string($chapter['title'] ?? null) ? trim($chapter['title']) : '',
				'image' => self::webUrl($chapter[$imageKey] ?? null),
				'url' => self::webUrl($chapter['url'] ?? null),
			];
			if (count($out) >= self::MAX_CHAPTERS) {
				break;
			}
		}
		usort($out, fn (array $a, array $b) => $a['start'] <=> $b['start']);
		return $out;
	}

	/** "01:02:03.5", "02:03" or "123" in seconds */
	private static function timestamp(string $value): ?float {
		if (preg_match('/^\s*(?:(\d+):)?(?:(\d+):)?(\d+(?:\.\d+)?)\s*$/', $value, $m) !== 1) {
			return null;
		}
		$parts = array_values(array_filter([$m[1] ?? '', $m[2] ?? ''], fn (string $p) => $p !== ''));
		$seconds = (float)$m[3];
		foreach (array_reverse($parts) as $i => $part) {
			$seconds += (float)((int)$part * (60 ** ($i + 1)));
		}
		return $seconds;
	}

	private static function webUrl(mixed $value): ?string {
		return is_string($value) && in_array(parse_url($value, PHP_URL_SCHEME), ['http', 'https'], true) ? $value : null;
	}
}
