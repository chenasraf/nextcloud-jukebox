<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;

/**
 * Subtitle files kept next to a video: `Film.srt`, `Film.en.srt`,
 * `Film.English.vtt`. Browsers only read WebVTT, so SRT is converted.
 *
 * @psalm-type SubtitleFile = array{file: File, label: string, language: ?string}
 */
class Subtitles {
	private const EXTENSIONS = ['srt', 'vtt'];
	/** A subtitle file is text; anything bigger isn't one */
	private const MAX_BYTES = 5 * 1024 * 1024;

	public function __construct(
		private IRootFolder $rootFolder,
	) {
	}

	/**
	 * @return list<SubtitleFile> In name order
	 */
	public function forVideo(string $videoPath): array {
		try {
			$video = $this->rootFolder->get($videoPath);
			$folder = $video->getParent();
		} catch (NotFoundException) {
			return [];
		}
		$base = pathinfo($video->getName(), PATHINFO_FILENAME);
		$found = [];
		foreach ($folder->getDirectoryListing() as $node) {
			if (!($node instanceof File) || $node->getSize() > self::MAX_BYTES) {
				continue;
			}
			$name = $node->getName();
			$extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
			$stem = pathinfo($name, PATHINFO_FILENAME);
			if (!in_array($extension, self::EXTENSIONS, true)
				|| !(strcasecmp($stem, $base) === 0 || stripos($stem, $base . '.') === 0)) {
				continue;
			}
			// What's between the video's name and the extension names the track: "en", "English", "en.forced"
			$tag = trim(substr($stem, strlen($base)), '.');
			$found[$name] = ['file' => $node, 'label' => self::label($tag), 'language' => self::language($tag)];
		}
		ksort($found, SORT_NATURAL | SORT_FLAG_CASE);
		return array_values($found);
	}

	/**
	 * The file as WebVTT
	 */
	public static function toWebVtt(string $text, string $extension): string {
		$text = (string)preg_replace('/^\xEF\xBB\xBF/', '', $text);
		// Old SRT files are often Windows-1252
		if (!mb_check_encoding($text, 'UTF-8')) {
			$text = (string)mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
		}
		$text = str_replace(["\r\n", "\r"], "\n", $text);
		if (strtolower($extension) === 'vtt') {
			return $text;
		}
		// SRT writes 00:01:02,345; WebVTT writes 00:01:02.345
		$text = (string)preg_replace('/(\d{1,2}:\d{2}:\d{2}),(\d{3})/', '$1.$2', $text);
		return "WEBVTT\n\n" . ltrim($text);
	}

	private static function label(string $tag): string {
		if ($tag === '') {
			return 'Subtitles';
		}
		$parts = array_map(fn (string $p) => strlen($p) <= 3 ? strtoupper($p) : ucfirst($p), explode('.', $tag));
		return implode(' · ', $parts);
	}

	/** A two- or three-letter code at the start of the tag, for the track's srclang */
	private static function language(string $tag): ?string {
		$first = strtolower(explode('.', $tag)[0]);
		return preg_match('/^[a-z]{2,3}(-[a-z]{2})?$/', $first) === 1 ? $first : null;
	}
}
