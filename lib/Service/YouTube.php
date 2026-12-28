<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\Db\YouTubeVideo;
use OCA\Jukebox\Db\YouTubeVideoMapper;
use OCA\Jukebox\Http\ResponseBody;
use OCP\Http\Client\IClientService;
use OCP\IL10N;

/**
 * Adds YouTube videos by link. Their details come from YouTube's public oEmbed
 * endpoint, which needs no API key, and they play in YouTube's own embedded
 * player, which is what YouTube's terms allow.
 */
class YouTube {
	private const OEMBED_URL = 'https://www.youtube.com/oembed';
	private const TIMEOUT_SECONDS = 15;

	public function __construct(
		private IClientService $clientService,
		private YouTubeVideoMapper $mapper,
		private IL10N $l,
	) {
	}

	/**
	 * The video id in a YouTube link: watch, youtu.be, shorts, live, embed and
	 * YouTube Music links, or a bare id
	 */
	public static function videoId(string $link): ?string {
		$link = trim($link);
		if (preg_match('/^[A-Za-z0-9_-]{11}$/', $link) === 1) {
			return $link;
		}
		if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $link) !== 1) {
			$link = 'https://' . $link;
		}
		$parts = parse_url($link);
		$host = strtolower($parts['host'] ?? '');
		$host = preg_replace('/^(www|m|music)\./', '', $host) ?? $host;
		$path = $parts['path'] ?? '';
		$candidate = null;
		if ($host === 'youtu.be') {
			$candidate = explode('/', ltrim($path, '/'))[0];
		} elseif ($host === 'youtube.com' || $host === 'youtube-nocookie.com') {
			if (preg_match('#^/(shorts|live|embed|v)/([^/?]+)#', $path, $match) === 1) {
				$candidate = $match[2];
			} elseif ($path === '/watch' || $path === '/watch/') {
				parse_str($parts['query'] ?? '', $query);
				$candidate = is_string($query['v'] ?? null) ? $query['v'] : null;
			}
		}
		return $candidate !== null && preg_match('/^[A-Za-z0-9_-]{11}$/', $candidate) === 1 ? $candidate : null;
	}

	/**
	 * Adds the video the link points to, or returns it when the listener
	 * already has it
	 *
	 * @throws YouTubeException When the link isn't a YouTube video, or YouTube
	 *                          won't describe it (removed, private, or not embeddable)
	 */
	public function add(string $userId, string $link): YouTubeVideo {
		$videoId = self::videoId($link);
		if ($videoId === null) {
			throw new YouTubeException($this->l->t('That isn’t a link to a YouTube video'));
		}
		$existing = $this->mapper->findByVideoId($userId, $videoId);
		if ($existing !== null) {
			// A video that came in from a followed channel becomes the user's
			// own, so it stays if they unfollow
			if ($existing->getChannelSubId() !== null) {
				$existing->setChannelSubId(null);
				$existing = $this->mapper->update($existing);
			}
			return $existing;
		}
		$details = $this->describe($videoId);

		$video = new YouTubeVideo();
		$video->setUserId($userId);
		$video->setVideoId($videoId);
		$video->setTitle(self::text($details['title'] ?? null, 512));
		$video->setChannelName(self::text($details['author_name'] ?? null, 255));
		$video->setChannelUrl(self::text($details['author_url'] ?? null, 512));
		$video->setThumbnailUrl(self::text($details['thumbnail_url'] ?? null, 512));
		$video->setAdded(time());
		return $this->mapper->insert($video);
	}

	/**
	 * @return array<string, mixed>
	 * @throws YouTubeException
	 */
	private function describe(string $videoId): array {
		$watchUrl = 'https://www.youtube.com/watch?v=' . $videoId;
		try {
			$response = $this->clientService->newClient()->get(self::OEMBED_URL, [
				'query' => ['url' => $watchUrl, 'format' => 'json'],
				'timeout' => self::TIMEOUT_SECONDS,
				'http_errors' => false,
			]);
		} catch (\Throwable $e) {
			throw new YouTubeException($this->l->t('Couldn’t reach YouTube'), 0, $e);
		}
		$status = $response->getStatusCode();
		if ($status === 401 || $status === 403) {
			throw new YouTubeException($this->l->t('This video can’t be played outside YouTube'));
		}
		if ($status === 404 || $status === 400) {
			throw new YouTubeException($this->l->t('This video is private or no longer on YouTube'));
		}
		if ($status !== 200) {
			throw new YouTubeException($this->l->t('YouTube didn’t answer as expected'));
		}
		/** @var mixed $details */
		$details = json_decode(ResponseBody::text($response, 1024 * 1024), true);
		if (!is_array($details)) {
			throw new YouTubeException($this->l->t('YouTube didn’t answer as expected'));
		}
		/** @var array<string, mixed> $details */
		return $details;
	}

	private static function text(mixed $value, int $max): ?string {
		if (!is_string($value) || trim($value) === '') {
			return null;
		}
		return mb_substr(trim($value), 0, $max);
	}
}
