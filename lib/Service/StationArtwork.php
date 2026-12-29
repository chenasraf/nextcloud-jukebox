<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\Controller\RadioController;
use OCA\Jukebox\Http\ResponseBody;
use OCP\Http\Client\IClientService;
use Psr\Log\LoggerInterface;

/**
 * Finds a picture for a radio station: the logo Radio Browser lists, or else
 * the icon or preview image the station's own website gives itself.
 *
 * Pictures are kept as data URLs, so every page and playlist shows them as is.
 */
class StationArtwork {
	private const MAX_PAGE_BYTES = 1_000_000;
	private const MAX_IMAGE_BYTES = 512_000;
	private const TIMEOUT = 10;
	/** Fetched in this order of preference, at most this many */
	private const MAX_TRIES = 4;

	public function __construct(
		private IClientService $clientService,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @param string|null $logoUrl The logo Radio Browser lists, if any
	 * @param string|null $homepage The station's website
	 * @return string|null A data URL, or null when neither gives a usable picture
	 */
	public function find(?string $logoUrl, ?string $homepage): ?string {
		if ($logoUrl !== null && $logoUrl !== '') {
			$picture = $this->fetchImage($logoUrl);
			if ($picture !== null) {
				return $picture;
			}
		}
		if ($homepage === null || !self::isWebUrl($homepage)) {
			return null;
		}

		try {
			$response = $this->clientService->newClient()->get($homepage, [
				'timeout' => self::TIMEOUT,
				'stream' => true,
				'headers' => ['User-Agent' => RadioController::USER_AGENT, 'Accept' => 'text/html'],
			]);
			$html = ResponseBody::text($response, self::MAX_PAGE_BYTES);
		} catch (\Throwable $e) {
			$this->logger->debug('Couldn’t read a station’s website for its picture', ['url' => $homepage, 'error' => $e->getMessage()]);
			$html = '';
		}

		foreach (array_slice(self::candidates($html, $homepage), 0, self::MAX_TRIES) as $url) {
			$picture = $this->fetchImage($url);
			if ($picture !== null) {
				return $picture;
			}
		}
		return null;
	}

	/**
	 * @return string|null A data URL, or null when the address doesn't give a picture
	 */
	public function fetchImage(string $url): ?string {
		if (!self::isWebUrl($url)) {
			return null;
		}
		try {
			// Nextcloud's HTTP client refuses addresses on the local network
			$response = $this->clientService->newClient()->get($url, [
				'timeout' => self::TIMEOUT,
				'stream' => true,
				'headers' => ['User-Agent' => RadioController::USER_AGENT, 'Accept' => 'image/*'],
			]);
			$bytes = ResponseBody::text($response, self::MAX_IMAGE_BYTES + 1);
		} catch (\Throwable $e) {
			$this->logger->debug('Couldn’t fetch a station picture', ['url' => $url, 'error' => $e->getMessage()]);
			return null;
		}
		return strlen($bytes) > self::MAX_IMAGE_BYTES ? null : self::dataUrl($bytes);
	}

	/**
	 * A picture as a data URL, when the bytes are an image a browser shows as
	 * one. SVG is left out: it can carry scripts.
	 */
	public static function dataUrl(string $bytes): ?string {
		$mime = match (true) {
			str_starts_with($bytes, "\x89PNG") => 'image/png',
			str_starts_with($bytes, "\xFF\xD8\xFF") => 'image/jpeg',
			str_starts_with($bytes, 'GIF8') => 'image/gif',
			str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP' => 'image/webp',
			str_starts_with($bytes, "\x00\x00\x01\x00") => 'image/x-icon',
			default => null,
		};
		return $mime === null ? null : 'data:' . $mime . ';base64,' . base64_encode($bytes);
	}

	/**
	 * The pictures a page names for itself, best first: app icons, by size,
	 * then sized icons, the preview image, other icons, and /favicon.ico
	 *
	 * @return list<string> Absolute addresses, each once
	 */
	public static function candidates(string $html, string $pageUrl): array {
		$scored = [];
		$add = function (string $href, int $score) use (&$scored, $pageUrl): void {
			$url = self::resolve(trim($href), $pageUrl);
			if ($url === null || preg_match('/\.svgz?(\?|#|$)/i', $url)) {
				return;
			}
			$scored[$url] = max($scored[$url] ?? 0, $score);
		};

		if ($html !== '') {
			$doc = new \DOMDocument();
			$previous = libxml_use_internal_errors(true);
			$doc->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
			libxml_clear_errors();
			libxml_use_internal_errors($previous);

			foreach ($doc->getElementsByTagName('link') as $link) {
				$rel = strtolower($link->getAttribute('rel'));
				$href = $link->getAttribute('href');
				if ($href === '' || str_contains(strtolower($link->getAttribute('type')), 'svg')) {
					continue;
				}
				$size = self::largestSize($link->getAttribute('sizes'));
				if (str_contains($rel, 'apple-touch-icon')) {
					$add($href, 1000 + ($size ?? 180));
				} elseif (preg_match('/(^|\s)icon(\s|$)/', $rel)) {
					$add($href, $size !== null ? 500 + $size : 100);
				}
			}
			foreach ($doc->getElementsByTagName('meta') as $meta) {
				$name = strtolower($meta->getAttribute('property') ?: $meta->getAttribute('name'));
				if (in_array($name, ['og:image', 'og:image:url', 'og:image:secure_url'], true)) {
					$add($meta->getAttribute('content'), 300);
				} elseif ($name === 'twitter:image') {
					$add($meta->getAttribute('content'), 250);
				}
			}
		}
		$add('/favicon.ico', 10);

		arsort($scored);
		return array_keys($scored);
	}

	/** The largest of a `sizes` attribute's sizes ("32x32 192x192"), null when none is given */
	private static function largestSize(string $sizes): ?int {
		$largest = null;
		foreach (preg_split('/\s+/', strtolower(trim($sizes))) ?: [] as $size) {
			if (preg_match('/^(\d+)x(\d+)$/', $size, $m)) {
				$largest = max($largest ?? 0, (int)$m[1]);
			}
		}
		return $largest;
	}

	/** An address as the page it's on would load it */
	private static function resolve(string $href, string $pageUrl): ?string {
		if ($href === '' || str_starts_with($href, 'data:')) {
			return null;
		}
		if (self::isWebUrl($href)) {
			return $href;
		}
		$base = parse_url($pageUrl);
		if (!is_array($base) || !isset($base['scheme'], $base['host'])) {
			return null;
		}
		$origin = $base['scheme'] . '://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '');
		if (str_starts_with($href, '//')) {
			return $base['scheme'] . ':' . $href;
		}
		if (str_starts_with($href, '/')) {
			return $origin . $href;
		}
		if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $href)) {
			return null;
		}
		$dir = preg_replace('#/[^/]*$#', '/', $base['path'] ?? '/');
		$dir = is_string($dir) && $dir !== '' ? $dir : '/';
		return $origin . $dir . $href;
	}

	private static function isWebUrl(string $url): bool {
		return filter_var($url, FILTER_VALIDATE_URL) !== false && preg_match('#^https?://#i', $url) === 1;
	}
}
