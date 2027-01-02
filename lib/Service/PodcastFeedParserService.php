<?php

declare(strict_types=1);

namespace OCA\Jukebox\Service;

use OCA\Jukebox\Http\ResponseBody;
use OCP\Http\Client\IClientService;
use Psr\Log\LoggerInterface;
use SimplePie\Item;
use SimplePie\SimplePie;

class PodcastFeedParserService {
	private const PODCAST_NAMESPACE = 'https://podcastindex.org/namespace/1.0';
	private const PSC_NAMESPACE = 'http://podlove.org/simple-chapters';
	/** Artwork bigger than this isn't stored */
	private const MAX_IMAGE_BYTES = 5 * 1024 * 1024;

	public function __construct(
		private LoggerInterface $logger,
		private PodcastFeedFetcher $fetcher,
		private IClientService $clientService,
	) {
	}

	/**
	 * Parse basic subscription metadata (title, image, etc.)
	 *
	 * @param string $url The URL of the podcast feed.
	 * @return array{
	 *     title: string|null,
	 *     description: string|null,
	 *     link: string|null,
	 *     author: string|null,
	 *     imageUrl: string|null
	 * }
	 *
	 * @throws \RuntimeException if feed is invalid
	 */
	public function parseSubscriptionMetadata(string $url): array {
		return $this->metadataOf($this->loadFeed($url));
	}

	/**
	 * The podcast's own details from a feed already downloaded
	 *
	 * @return array{
	 *     title: string|null,
	 *     description: string|null,
	 *     link: string|null,
	 *     author: string|null,
	 *     imageUrl: string|null
	 * }
	 *
	 * @throws \RuntimeException If the feed cannot be parsed.
	 */
	public function parseSubscriptionMetadataFromXml(string $xml): array {
		return $this->metadataOf($this->feedFromXml($xml));
	}

	/**
	 * @return array{
	 *     title: string|null,
	 *     description: string|null,
	 *     link: string|null,
	 *     author: string|null,
	 *     imageUrl: string|null
	 * }
	 */
	private function metadataOf(SimplePie $feed): array {
		return [
			'title' => self::plainText($feed->get_title()),
			'description' => $feed->get_description(),
			'link' => $feed->get_link(),
			'author' => self::plainText($feed->get_author()?->get_name()),
			'imageUrl' => $feed->get_image_url(),
		];
	}

	/**
	 * Parse episode entries only.
	 *
	 * @param string $feedUrl The URL of the podcast feed.
	 * @return list<array{
	 * 	 guid: string|null,
	 * 	 title: string|null,
	 * 	 pubDate: \DateTimeInterface|null,
	 * 	 duration: int|null,
	 * 	 mediaUrl: string|null,
	 * 	 description: string|null,
	 * 	 chaptersUrl: string|null,
	 * 	 chapters: list<array{start: float, title: string, image: ?string, url: ?string}>|null
	 * }>
	 *
	 * @throws \RuntimeException If the feed cannot be parsed.
	 */
	public function parseEpisodes(string $feedUrl): array {
		return $this->episodesOf($this->loadFeed($feedUrl));
	}

	/**
	 * Parse episode entries from a feed that's already downloaded.
	 *
	 * @return list<array{
	 * 	 guid: string|null,
	 * 	 title: string|null,
	 * 	 pubDate: \DateTimeInterface|null,
	 * 	 duration: int|null,
	 * 	 mediaUrl: string|null,
	 * 	 description: string|null,
	 * 	 chaptersUrl: string|null,
	 * 	 chapters: list<array{start: float, title: string, image: ?string, url: ?string}>|null
	 * }>
	 *
	 * @throws \RuntimeException If the feed cannot be parsed.
	 */
	public function parseEpisodesFromXml(string $xml): array {
		return $this->episodesOf($this->feedFromXml($xml));
	}

	/**
	 * @return list<array{
	 * 	 guid: string|null,
	 * 	 title: string|null,
	 * 	 pubDate: \DateTimeInterface|null,
	 * 	 duration: int|null,
	 * 	 mediaUrl: string|null,
	 * 	 description: string|null,
	 * 	 chaptersUrl: string|null,
	 * 	 chapters: list<array{start: float, title: string, image: ?string, url: ?string}>|null
	 * }>
	 */
	private function episodesOf(SimplePie $feed): array {
		$episodes = [];

		foreach ($feed->get_items() as $item) {
			$enclosure = $item->get_enclosure();

			$episodes[] = [
				'guid' => $item->get_id(),
				'title' => self::plainText($item->get_title()),
				'pubDate' => ($date = $item->get_date('c')) !== null && $date !== '' ? new \DateTimeImmutable($date) : null,
				'duration' => $this->parseDuration($item),
				'mediaUrl' => $enclosure?->get_link(),
				// The full show notes (content:encoded) when the feed has them, else the summary
				'description' => self::orNull($item->get_content()) ?? $item->get_description(),
				'chaptersUrl' => $this->chaptersUrl($item),
				'chapters' => $this->simpleChapters($item),
			];
		}

		return $episodes;
	}

	/**
	 * Load and initialize a SimplePie feed from a URL.
	 *
	 * @param string $url The feed URL.
	 * @return SimplePie The initialized feed object.
	 * @throws \RuntimeException If the feed cannot be parsed.
	 */
	/**
	 * SimplePie returns titles HTML-escaped ("Note 10 &amp; Note 10+"); stored
	 * values are plain text, which the frontend escapes itself.
	 */
	public static function plainText(?string $value): ?string {
		if ($value === null) {
			return null;
		}
		return trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	}

	/**
	 * Downloads through Nextcloud's HTTP client, so the admin's proxy and the
	 * block on local addresses apply; SimplePie only ever parses
	 *
	 * @throws \RuntimeException When the feed can't be downloaded or parsed
	 */
	private function loadFeed(string $url): SimplePie {
		try {
			$xml = (string)$this->fetcher->fetch($url)->body;
		} catch (\Throwable $e) {
			$this->logger->warning('Failed to download feed: ' . $e->getMessage(), ['url' => $url]);
			throw new \RuntimeException('Failed to download podcast feed: ' . $e->getMessage(), 0, $e);
		}
		return $this->feedFromXml($xml);
	}

	/**
	 * @throws \RuntimeException When the feed can't be parsed
	 */
	private function feedFromXml(string $xml): SimplePie {
		$feed = new SimplePie();
		$feed->set_raw_data($xml);
		$feed->enable_cache(false);
		$feed->init();
		$error = $feed->error();
		if ($error !== null && $error !== '' && $error !== []) {
			$message = is_array($error) ? implode('; ', $error) : $error;
			$this->logger->warning('Failed to parse feed: ' . $message);
			throw new \RuntimeException('Failed to parse podcast feed: ' . $message);
		}
		return $feed;
	}

	/**
	 * A value deep in SimplePie's nested tag arrays, or null where any level is missing
	 *
	 * @param list<int|string> $path
	 */
	private static function dig(mixed $value, array $path): mixed {
		foreach ($path as $key) {
			if (!is_array($value) || !array_key_exists($key, $value)) {
				return null;
			}
			/** @var mixed $value */
			$value = $value[$key];
		}
		return $value;
	}

	private static function orNull(?string $value): ?string {
		return $value === null || $value === '' ? null : $value;
	}

	/** A Podcasting 2.0 chapters file (`<podcast:chapters url="…" type="application/json+chapters"/>`) */
	private function chaptersUrl(Item $item): ?string {
		$tags = $item->get_item_tags(self::PODCAST_NAMESPACE, 'chapters');
		/** @var mixed $url */
		$url = self::dig($tags, [0, 'attribs', '', 'url']);
		return is_string($url) && $url !== '' ? $url : null;
	}

	/**
	 * Podlove Simple Chapters listed in the feed itself
	 *
	 * @return list<array{start: float, title: string, image: ?string, url: ?string}>|null
	 */
	private function simpleChapters(Item $item): ?array {
		$tags = $item->get_item_tags(self::PSC_NAMESPACE, 'chapters');
		/** @var mixed $children */
		$children = self::dig($tags, [0, 'child', self::PSC_NAMESPACE, 'chapter']);
		if (!is_array($children) || $children === []) {
			return null;
		}
		$attributes = [];
		/** @var mixed $child */
		foreach ($children as $child) {
			$found = is_array($child) && is_array($child['attribs'][''] ?? null) ? $child['attribs'][''] : [];
			$chapter = [];
			/** @var mixed $value */
			foreach ($found as $name => $value) {
				if (is_scalar($value)) {
					$chapter[(string)$name] = (string)$value;
				}
			}
			$attributes[] = $chapter;
		}
		return PodcastChapters::fromSimpleChapters($attributes);
	}

	/**
	 * Parse the duration of a podcast episode item.
	 *
	 * @param Item $item The SimplePie item.
	 * @return int|null Duration in seconds, or null if not available.
	 */
	private function parseDuration(Item $item): ?int {
		$durationTag = $item->get_item_tags('http://www.itunes.com/dtds/podcast-1.0.dtd', 'duration');
		$raw = $durationTag[0]['data'] ?? null;

		if (!is_string($raw)) {
			return null;
		}

		// "SS", "MM:SS" or "HH:MM:SS"
		$seconds = 0;
		foreach (explode(':', $raw) as $part) {
			$seconds = $seconds * 60 + (int)$part;
		}
		return $seconds;
	}

	/**
	 * Fetch an image from a URL and encode it as a base64 data URI
	 *
	 * @return string|null The data URI, or null when the URL doesn't give an image
	 */
	public function fetchImageBase64(string $imageUrl): ?string {
		if (filter_var($imageUrl, FILTER_VALIDATE_URL) === false) {
			return null;
		}
		try {
			$response = $this->clientService->newClient()->get($imageUrl, [
				'timeout' => 15,
				'stream' => true,
				'headers' => ['Accept' => 'image/*'],
			]);
			$bytes = ResponseBody::text($response, self::MAX_IMAGE_BYTES + 1);
		} catch (\Throwable $e) {
			$this->logger->warning('Failed to fetch podcast image', ['url' => $imageUrl, 'error' => $e->getMessage()]);
			return null;
		}
		if ($bytes === '' || strlen($bytes) > self::MAX_IMAGE_BYTES) {
			return null;
		}
		// The bytes decide, not the server's Content-Type, which is often wrong
		$mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
		if (!is_string($mimeType) || !str_starts_with($mimeType, 'image/')) {
			return null;
		}
		return 'data:' . $mimeType . ';base64,' . base64_encode($bytes);
	}
}
