<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

/**
 * Reads a show, season and episode out of a video's path, the way people
 * name them: `Show S01E02 - Title.mkv`, `Show.1x02.Title.mp4`, or
 * `Show/Season 1/02 - Title.mkv`.
 *
 * @psalm-type ParsedEpisode = array{series: string, season: int, episode: int, title: ?string}
 */
final class EpisodeName {
	/** Release details that end a title: resolution, source, codec, group tags */
	private const JUNK = '/\b(?:\d{3,4}p|[0-9]{3,4}x[0-9]{3,4}|web[- ]?(?:dl|rip)?|blu[- ]?ray|bdrip|brrip|hdtv|dvdrip|hdrip|x26[45]|h\.?26[45]|hevc|avc|aac\d?(?:\.\d)?|ac3|dts|ddp?5\.1|10bit|proper|repack|internal)\b.*$/i';

	/**
	 * @return ParsedEpisode|null Null for a video that isn't an episode, such as a film
	 */
	public static function parse(string $path): ?array {
		$segments = array_values(array_filter(explode('/', $path), fn (string $s) => $s !== ''));
		if ($segments === []) {
			return null;
		}
		$file = (string)preg_replace('/\.[A-Za-z0-9]{2,4}$/', '', array_pop($segments));
		// Folders above the file, nearest first
		$folders = array_reverse($segments);

		// "S01E02", "s1e2", "S01.E02"
		if (preg_match('/^(.*?)[ ._\-\[(]*(?<![a-z0-9])S(\d{1,2})[ ._]?E(\d{1,3})(?![0-9])(.*)$/i', $file, $m) === 1
			// "1x02"
			|| preg_match('/^(.*?)[ ._\-\[(]*(?<![a-z0-9])(\d{1,2})x(\d{2,3})(?![0-9])(.*)$/i', $file, $m) === 1) {
			$series = self::clean($m[1]) ?? self::showFolder($folders);
			if ($series === null) {
				return null;
			}
			return [
				'series' => $series,
				'season' => (int)$m[2],
				'episode' => (int)$m[3],
				'title' => self::title($m[4]),
			];
		}

		// "Show/Season 1/02 - Title"
		$season = isset($folders[0]) ? self::seasonOf($folders[0]) : null;
		if ($season !== null && preg_match('/^(?:e(?:p(?:isode)?)?[ ._]?)?(\d{1,3})\b(.*)$/i', $file, $m) === 1) {
			$series = self::showFolder($folders);
			if ($series === null) {
				return null;
			}
			return ['series' => $series, 'season' => $season, 'episode' => (int)$m[1], 'title' => self::title($m[2])];
		}

		return null;
	}

	/** The show's folder: the nearest one that isn't a season folder */
	private static function showFolder(array $folders): ?string {
		foreach ($folders as $folder) {
			if (!is_string($folder) || self::seasonOf($folder) !== null) {
				continue;
			}
			// The storage's own folders say nothing about the show
			if (in_array(strtolower($folder), ['files', 'videos', 'video', 'tv', 'tv shows', 'shows', 'series'], true)) {
				return null;
			}
			return self::clean($folder);
		}
		return null;
	}

	/** "Season 1", "Season 01", "S01", "Series 2" */
	private static function seasonOf(string $folder): ?int {
		return preg_match('/^(?:season|series|s)[ ._]?(\d{1,2})$/i', trim($folder), $m) === 1 ? (int)$m[1] : null;
	}

	private static function title(string $rest): ?string {
		return self::clean((string)preg_replace(self::JUNK, '', $rest));
	}

	/** Dots and underscores to spaces, no edge punctuation, no year in brackets */
	private static function clean(string $text): ?string {
		$text = str_replace(['.', '_'], ' ', $text);
		$text = (string)preg_replace('/\s*[\[(]\d{4}[\])]\s*$/', '', $text);
		$text = trim((string)preg_replace('/\s+/', ' ', $text), ' -–—:[](){}');
		return $text === '' ? null : $text;
	}
}
