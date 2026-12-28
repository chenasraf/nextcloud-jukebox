<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

/**
 * M3U and M3U8 playlists: one file path or web address per line, each
 * optionally named by the `#EXTINF:<seconds>,<Artist - Title>` line above it.
 *
 * @psalm-type M3uEntry = array{location: string, title: ?string, duration: ?int}
 */
final class M3u {
	/**
	 * @return list<M3uEntry> In the file's order
	 */
	public static function parse(string $text): array {
		$text = (string)preg_replace('/^\xEF\xBB\xBF/', '', $text);
		// Plain .m3u files from older players are often Windows-1252
		if (!mb_check_encoding($text, 'UTF-8')) {
			$text = (string)mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
		}
		$entries = [];
		$title = null;
		$duration = null;
		foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
			$line = trim($line);
			if ($line === '') {
				continue;
			}
			if (preg_match('/^#EXTINF:\s*(-?\d+)[^,]*,(.*)$/i', $line, $m) === 1) {
				$duration = (int)$m[1] > 0 ? (int)$m[1] : null;
				$title = trim($m[2]) !== '' ? trim($m[2]) : null;
				continue;
			}
			if (str_starts_with($line, '#')) {
				continue;
			}
			$entries[] = ['location' => $line, 'title' => $title, 'duration' => $duration];
			$title = null;
			$duration = null;
		}
		return $entries;
	}

	/**
	 * @param list<M3uEntry> $entries
	 */
	public static function build(array $entries): string {
		$lines = ['#EXTM3U'];
		foreach ($entries as $entry) {
			// One line each: no line breaks inside a title or a location
			$title = str_replace(["\r", "\n"], ' ', (string)$entry['title']);
			$lines[] = '#EXTINF:' . ($entry['duration'] ?? -1) . ',' . $title;
			$lines[] = str_replace(["\r", "\n"], '', $entry['location']);
		}
		return implode("\n", $lines) . "\n";
	}
}
