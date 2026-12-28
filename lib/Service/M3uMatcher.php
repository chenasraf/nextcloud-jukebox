<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

/**
 * Finds the library item an M3U line means. Playlists made elsewhere point at
 * paths on another computer, relative to the playlist, or by name only, so a
 * line is tried as: the same path in the user's files, the longest matching
 * path ending, a file name only one file has, then the `Artist - Title` its
 * #EXTINF line gives.
 *
 * @psalm-type LibraryFile = array{type: 'track'|'video', id: int, path: string, title: ?string, artist: ?string, albumArtist?: ?string}
 * @psalm-import-type M3uEntry from M3u
 */
final class M3uMatcher {
	/** @var array<string, list<LibraryFile>> By lower-cased file name */
	private array $byName = [];
	/** @var array<string, LibraryFile> By lower-cased "artist - title" */
	private array $byTitle = [];

	/**
	 * @param list<LibraryFile> $files Paths relative to the user's files, without a leading slash
	 * @param array<string, array{type: 'radio'|'podcast'|'youtube', id: string}> $urls Stations, episodes and YouTube videos by their address
	 */
	public function __construct(
		array $files,
		private array $urls,
	) {
		foreach ($files as $file) {
			$this->byName[mb_strtolower(basename($file['path']))][] = $file;
			// Players write "Artist - Title" with either the song's artist or the album's
			foreach ([$file['artist'], $file['albumArtist'] ?? null] as $artist) {
				if ($file['title'] !== null && $artist !== null) {
					$this->byTitle[mb_strtolower($artist . ' - ' . $file['title'])] ??= $file;
				}
			}
		}
	}

	/**
	 * @param M3uEntry $entry
	 * @return array{type: string, id: string}|null
	 */
	public function match(array $entry): ?array {
		$location = $entry['location'];
		if (preg_match('#^https?://#i', $location) === 1) {
			$hit = $this->urls[$location] ?? null;
			return $hit === null ? null : ['type' => $hit['type'], 'id' => $hit['id']];
		}

		$wanted = self::normalize($location);
		$candidates = $this->byName[mb_strtolower(basename($wanted))] ?? [];
		$best = null;
		$bestScore = 0;
		foreach ($candidates as $file) {
			$score = self::sharedTail(mb_strtolower($file['path']), mb_strtolower($wanted));
			if ($score > $bestScore) {
				[$best, $bestScore] = [$file, $score];
			}
		}
		// A file name shared by several files only counts with a folder in common
		if ($best !== null && (count($candidates) === 1 || $bestScore > 1)) {
			return ['type' => $best['type'], 'id' => (string)$best['id']];
		}

		$title = $entry['title'] === null ? null : ($this->byTitle[mb_strtolower($entry['title'])] ?? null);
		return $title === null ? null : ['type' => $title['type'], 'id' => (string)$title['id']];
	}

	/** Forward slashes, no drive letter, no "./" or "../" steps, no leading slash */
	private static function normalize(string $path): string {
		$path = str_replace('\\', '/', $path);
		$path = (string)preg_replace('#^[a-z]:/#i', '', $path);
		$path = (string)preg_replace('#^file://#i', '', $path);
		$parts = array_filter(explode('/', rawurldecode($path)), fn (string $p) => $p !== '' && $p !== '.' && $p !== '..');
		return implode('/', $parts);
	}

	/** How many trailing path segments two paths have in common */
	private static function sharedTail(string $a, string $b): int {
		$left = array_reverse(explode('/', $a));
		$right = array_reverse(explode('/', $b));
		$count = 0;
		while (isset($left[$count], $right[$count]) && $left[$count] === $right[$count]) {
			$count++;
		}
		return $count;
	}
}
