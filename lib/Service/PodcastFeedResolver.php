<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

/**
 * Finds the feed behind a link people share for a podcast: an Apple Podcasts
 * or Overcast page, another podcast app's page, or the podcast's own website.
 */
class PodcastFeedResolver {
	private const FEED_TYPES = ['application/rss+xml', 'application/atom+xml', 'application/xml', 'text/xml'];
	/** Enough of a page to reach its <head>, where feed links live */
	private const MAX_PAGE_BYTES = 1_048_576;

	public function __construct(
		private PodcastDirectory $directory,
		private PodcastFeedFetcher $fetcher,
	) {
	}

	/**
	 * The Apple Podcasts ID in a link to a podcast's page on Apple Podcasts or
	 * on an app that names podcasts by it (Overcast), or null for other links
	 */
	public static function appleId(string $url): ?int {
		$host = strtolower((string)parse_url($url, PHP_URL_HOST));
		$path = (string)parse_url($url, PHP_URL_PATH);
		if (in_array($host, ['podcasts.apple.com', 'itunes.apple.com'], true) && preg_match('#/id(\d+)#', $path, $m) === 1) {
			return (int)$m[1];
		}
		if (in_array($host, ['overcast.fm', 'www.overcast.fm'], true) && preg_match('#^/itunes(\d+)#', $path, $m) === 1) {
			return (int)$m[1];
		}
		return null;
	}

	/**
	 * The feed of a podcast directory link without downloading the page
	 *
	 * @return string|false|null The feed address; false when the directory lists
	 *                           the podcast with no public feed; null when the
	 *                           link isn't a directory link (or the lookup failed)
	 */
	public function fromDirectoryLink(string $url): string|false|null {
		$id = self::appleId($url);
		if ($id === null) {
			return null;
		}
		try {
			return $this->directory->feedUrl($id) ?? false;
		} catch (\Throwable) {
			// The page itself may still name its feed
			return null;
		}
	}

	/**
	 * The feed a web page names in its `<link rel="alternate">`, or null when
	 * it names none or can't be downloaded
	 */
	public function discover(string $pageUrl): ?string {
		try {
			$html = (string)$this->fetcher->fetch($pageUrl)->body;
		} catch (\Throwable) {
			return null;
		}
		return self::feedLinkIn(substr($html, 0, self::MAX_PAGE_BYTES), $pageUrl);
	}

	public static function feedLinkIn(string $html, string $pageUrl): ?string {
		if ($html === '' || trim($html) === '') {
			return null;
		}
		$doc = new \DOMDocument();
		$previous = libxml_use_internal_errors(true);
		try {
			$doc->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors($previous);
		}
		foreach ($doc->getElementsByTagName('link') as $link) {
			$rel = preg_split('/\s+/', strtolower(trim($link->getAttribute('rel')))) ?: [];
			$type = strtolower(trim(explode(';', $link->getAttribute('type'))[0]));
			$href = trim($link->getAttribute('href'));
			if (in_array('alternate', $rel, true) && in_array($type, self::FEED_TYPES, true) && $href !== '') {
				return self::absolute($href, $pageUrl);
			}
		}
		return null;
	}

	/**
	 * A link from a page as a full address
	 */
	private static function absolute(string $href, string $base): ?string {
		if (preg_match('#^https?://#i', $href) === 1) {
			return $href;
		}
		$parts = parse_url($base);
		if (!isset($parts['scheme'], $parts['host'])) {
			return null;
		}
		if (str_starts_with($href, '//')) {
			return $parts['scheme'] . ':' . $href;
		}
		$origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
		if (str_starts_with($href, '/')) {
			return $origin . $href;
		}
		$dir = preg_replace('#/[^/]*$#', '/', $parts['path'] ?? '/') ?? '/';
		return $origin . ($dir === '' ? '/' : $dir) . $href;
	}
}
