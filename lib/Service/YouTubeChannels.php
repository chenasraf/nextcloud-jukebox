<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\Db\YouTubeChannel;
use OCA\Jukebox\Db\YouTubeChannelMapper;
use OCA\Jukebox\Db\YouTubeVideo;
use OCA\Jukebox\Db\YouTubeVideoMapper;
use OCA\Jukebox\Http\ResponseBody;
use OCP\Http\Client\IClientService;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Followed YouTube channels. Each channel's public feed lists its latest
 * videos, with no API key; the channel page is read once, to find the channel
 * id behind an @handle and the channel's name and picture.
 */
class YouTubeChannels {
	/** Each channel's feed is read this often */
	public const INTERVAL_SECONDS = 3600;
	private const TIMEOUT_SECONDS = 20;
	private const MAX_PAGE_BYTES = 4 * 1024 * 1024;
	private const CHANNEL_ID = '/^UC[A-Za-z0-9_-]{22}$/';
	/**
	 * Servers in the EU are sent to a cookie consent page instead of the
	 * channel; this says consent was already given, to essential cookies only.
	 */
	private const CONSENT_COOKIE = 'SOCS=CAI; CONSENT=YES+1';

	public function __construct(
		private IClientService $clientService,
		private YouTubeChannelMapper $channels,
		private YouTubeVideoMapper $videos,
		private IL10N $l,
		private LoggerInterface $logger,
		private YouTubeNotifications $notifications,
	) {
	}

	/**
	 * Where a channel link points: the channel id when the link says it, or
	 * the channel page to read it from
	 *
	 * @return array{id: ?string, page: ?string}|null Null when it isn't a channel link
	 */
	public static function parseLink(string $link): ?array {
		$link = trim($link);
		if (preg_match(self::CHANNEL_ID, $link) === 1) {
			return ['id' => $link, 'page' => null];
		}
		if (preg_match('#^@[\w.-]+$#u', $link) === 1) {
			return ['id' => null, 'page' => 'https://www.youtube.com/' . $link];
		}
		if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $link) !== 1) {
			$link = 'https://' . $link;
		}
		$parts = parse_url($link);
		$host = strtolower($parts['host'] ?? '');
		$host = preg_replace('/^(www|m)\./', '', $host) ?? $host;
		if ($host !== 'youtube.com') {
			return null;
		}
		$path = rtrim($parts['path'] ?? '', '/');
		if ($path === '/feeds/videos.xml') {
			parse_str($parts['query'] ?? '', $query);
			$id = is_string($query['channel_id'] ?? null) ? $query['channel_id'] : '';
			return preg_match(self::CHANNEL_ID, $id) === 1 ? ['id' => $id, 'page' => null] : null;
		}
		if (preg_match('#^/channel/([^/]+)#', $path, $match) === 1) {
			return preg_match(self::CHANNEL_ID, $match[1]) === 1 ? ['id' => $match[1], 'page' => null] : null;
		}
		if (preg_match('#^/(@[^/]+|c/[^/]+|user/[^/]+)#u', $path, $match) === 1) {
			return ['id' => null, 'page' => 'https://www.youtube.com/' . $match[1]];
		}
		return null;
	}

	/**
	 * Follows the channel and brings in its latest videos, or returns it when
	 * the user already follows it
	 *
	 * @throws YouTubeException When the link isn't a channel, or YouTube can't be read
	 */
	public function follow(string $userId, string $link): YouTubeChannel {
		$target = self::parseLink($link);
		if ($target === null) {
			throw new YouTubeException($this->l->t('That isn’t a link to a YouTube channel'));
		}
		if ($target['page'] !== null) {
			$details = $this->readChannelPage($target['page']);
		} else {
			// The id is known; the page only adds the name and picture, which
			// the feed partly makes up for
			try {
				$details = $this->readChannelPage('https://www.youtube.com/channel/' . (string)$target['id']);
			} catch (YouTubeException) {
				$details = ['id' => null, 'title' => null, 'thumbnail' => null];
			}
		}
		$channelId = $target['id'] ?? $details['id'];
		if ($channelId === null) {
			throw new YouTubeException($this->l->t('Couldn’t find that channel on YouTube'));
		}
		$existing = $this->channels->findByChannelId($userId, $channelId);
		if ($existing !== null) {
			return $existing;
		}

		$feed = $this->readFeed($channelId);
		$channel = new YouTubeChannel();
		$channel->setUserId($userId);
		$channel->setChannelId($channelId);
		$channel->setTitle(self::text($details['title'] ?? $feed['title'], 255));
		$channel->setThumbnailUrl(self::text($details['thumbnail'], 512));
		$channel->setAdded(time());
		$channel->setLastChecked(time());
		$channel = $this->channels->insert($channel);
		$this->store($channel, $feed['videos']);
		return $channel;
	}

	/**
	 * Takes in the videos a channel published since its feed was last read
	 *
	 * @return int How many came in
	 */
	public function refresh(YouTubeChannel $channel): int {
		// The first read brings in the channel's recent videos, which aren't news
		$firstRead = $channel->getLastChecked() === null;
		$channel->setLastChecked(time());
		try {
			$feed = $this->readFeed($channel->getChannelId());
		} catch (YouTubeException $e) {
			$channel->setLastError(self::text($e->getMessage(), 512));
			$this->channels->update($channel);
			return 0;
		}
		$channel->setLastError(null);
		if ($channel->getTitle() === null && $feed['title'] !== null) {
			$channel->setTitle(self::text($feed['title'], 255));
		}
		$this->channels->update($channel);
		$added = $this->store($channel, $feed['videos']);
		if (!$firstRead) {
			$this->notifications->newVideos($channel, $added);
		}
		return count($added);
	}

	/**
	 * Refreshes the channels of all users that are due, for the background job
	 */
	public function refreshDue(int $limit = 200): void {
		foreach ($this->channels->findDue(time() - self::INTERVAL_SECONDS + 300, $limit) as $channel) {
			try {
				$this->refresh($channel);
			} catch (\Throwable $e) {
				$this->logger->warning('Couldn’t refresh a YouTube channel: ' . $e->getMessage(), ['channelId' => $channel->getChannelId()]);
			}
		}
	}

	/**
	 * Stops following; the channel's videos go, except those in a playlist
	 */
	public function unfollow(YouTubeChannel $channel): void {
		$this->notifications->dismiss($channel->getUserId(), $channel->getId());
		$this->videos->releaseChannel($channel->getId());
		$this->channels->delete($channel);
	}

	/**
	 * @param list<array{videoId: string, title: ?string, published: ?int}> $entries
	 * @return list<YouTubeVideo> The videos that weren't there before
	 */
	private function store(YouTubeChannel $channel, array $entries): array {
		$userId = $channel->getUserId();
		$have = $this->videos->existing($userId, array_column($entries, 'videoId'));
		$added = [];
		$now = time();
		foreach ($entries as $entry) {
			if (isset($have[$entry['videoId']])) {
				continue;
			}
			$video = new YouTubeVideo();
			$video->setUserId($userId);
			$video->setVideoId($entry['videoId']);
			$video->setTitle(self::text($entry['title'], 512));
			$video->setChannelName($channel->getTitle());
			$video->setChannelUrl('https://www.youtube.com/channel/' . $channel->getChannelId());
			$video->setThumbnailUrl('https://i.ytimg.com/vi/' . $entry['videoId'] . '/hqdefault.jpg');
			$video->setChannelSubId($channel->getId());
			$video->setPublished($entry['published']);
			$video->setAdded($now);
			$added[] = $this->videos->insert($video);
		}
		return $added;
	}

	/**
	 * @return array{id: ?string, title: ?string, thumbnail: ?string}
	 * @throws YouTubeException
	 */
	private function readChannelPage(string $url): array {
		$html = $this->get($url, self::MAX_PAGE_BYTES);
		$id = null;
		if (preg_match('#<link rel="canonical" href="https://www\.youtube\.com/channel/(UC[A-Za-z0-9_-]{22})"#', $html, $match) === 1
			|| preg_match('#itemprop="identifier" content="(UC[A-Za-z0-9_-]{22})"#', $html, $match) === 1) {
			$id = $match[1];
		}
		return [
			'id' => $id,
			'title' => self::meta($html, 'og:title'),
			'thumbnail' => self::meta($html, 'og:image'),
		];
	}

	/**
	 * @return array{title: ?string, videos: list<array{videoId: string, title: ?string, published: ?int}>}
	 * @throws YouTubeException
	 */
	public function readFeed(string $channelId): array {
		$xml = $this->get('https://www.youtube.com/feeds/videos.xml?channel_id=' . rawurlencode($channelId), self::MAX_PAGE_BYTES);
		return self::parseFeed($xml) ?? throw new YouTubeException($this->l->t('YouTube didn’t answer as expected'));
	}

	/**
	 * @return array{title: ?string, videos: list<array{videoId: string, title: ?string, published: ?int}>}|null
	 */
	public static function parseFeed(string $xml): ?array {
		$previous = libxml_use_internal_errors(true);
		$feed = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
		libxml_use_internal_errors($previous);
		if ($feed === false) {
			return null;
		}
		$videos = [];
		foreach ($feed->entry ?? [] as $entry) {
			$videoId = (string)($entry->children('http://www.youtube.com/xml/schemas/2015')->videoId ?? '');
			if (preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId) !== 1) {
				continue;
			}
			$published = strtotime((string)$entry->published);
			$videos[] = [
				'videoId' => $videoId,
				'title' => self::text((string)$entry->title, 512),
				'published' => $published === false ? null : $published,
			];
		}
		return ['title' => self::text((string)$feed->title, 255), 'videos' => $videos];
	}

	/**
	 * @throws YouTubeException
	 */
	private function get(string $url, int $maxBytes): string {
		try {
			$response = $this->clientService->newClient()->get($url, [
				'headers' => ['Cookie' => self::CONSENT_COOKIE, 'Accept-Language' => 'en'],
				'timeout' => self::TIMEOUT_SECONDS,
				'http_errors' => false,
			]);
		} catch (\Throwable $e) {
			throw new YouTubeException($this->l->t('Couldn’t reach YouTube'), 0, $e);
		}
		$status = $response->getStatusCode();
		if ($status === 404) {
			throw new YouTubeException($this->l->t('Couldn’t find that channel on YouTube'));
		}
		if ($status !== 200) {
			throw new YouTubeException($this->l->t('YouTube didn’t answer as expected'));
		}
		return ResponseBody::text($response, $maxBytes);
	}

	private static function meta(string $html, string $property): ?string {
		if (preg_match('#<meta property="' . preg_quote($property, '#') . '" content="([^"]*)"#', $html, $match) !== 1) {
			return null;
		}
		return self::text(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5), 512);
	}

	private static function text(?string $value, int $max): ?string {
		if ($value === null || trim($value) === '') {
			return null;
		}
		return mb_substr(trim($value), 0, $max);
	}
}
