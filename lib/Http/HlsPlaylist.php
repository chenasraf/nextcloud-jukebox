<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Http;

/**
 * HLS playlists (.m3u8), which stations that stream in segments serve. Their
 * addresses are usually relative, and relayed as they are they'd point into
 * Jukebox instead of at the station, so they're made absolute.
 */
final class HlsPlaylist {
	private const TYPES = ['application/vnd.apple.mpegurl', 'application/x-mpegurl', 'audio/mpegurl', 'audio/x-mpegurl'];

	/**
	 * Whether a response is an HLS playlist, by its type or, for servers that
	 * send a generic one, its address
	 */
	public static function is(string $contentType, string $url): bool {
		$type = strtolower(trim(explode(';', $contentType)[0]));
		if (in_array($type, self::TYPES, true)) {
			return true;
		}
		$path = (string)parse_url($url, PHP_URL_PATH);
		return str_ends_with(strtolower($path), '.m3u8') && !str_starts_with($type, 'audio/') && !str_starts_with($type, 'video/');
	}

	/**
	 * The playlist with every address in it (segments, variant playlists, and
	 * the URI attributes of keys, maps and alternative renditions) made
	 * absolute against where it was fetched from
	 */
	public static function absolute(string $playlist, string $url): string {
		$lines = preg_split('/\r\n|\n|\r/', $playlist) ?: [];
		foreach ($lines as &$line) {
			$trimmed = trim($line);
			if ($trimmed === '') {
				continue;
			}
			if (str_starts_with($trimmed, '#')) {
				$line = (string)preg_replace_callback(
					'/URI="([^"]*)"/',
					fn (array $m) => 'URI="' . self::resolve($url, $m[1]) . '"',
					$line,
				);
				continue;
			}
			$line = self::resolve($url, $trimmed);
		}
		unset($line);
		return implode("\n", $lines);
	}

	private static function resolve(string $base, string $uri): string {
		// A bare query keeps the playlist's own path
		if (str_starts_with($uri, '?')) {
			return explode('?', $base, 2)[0] . $uri;
		}
		return RemoteMedia::resolve($base, $uri);
	}
}
