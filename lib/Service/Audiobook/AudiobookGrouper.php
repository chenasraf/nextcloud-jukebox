<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service\Audiobook;

/**
 * Turns the audio files of one folder into books:
 *
 * - each .m4b is a book, except files numbered "Part N" whose titles match
 *   up to that suffix, which are the parts of one book;
 * - the folder's other audio files together are one book, a chapter per file.
 *
 * Series come from tags ("Title - Series, Book 8"), from the folder name
 * ("Title (Series, #5)"), or from a series folder named "Author - Series".
 */
final class AudiobookGrouper {
	private const PART_SUFFIX = '/\s*[-–—:,]?\s*\b(?:part|pt\.?)\s*(\d+)\s*$/iu';
	private const LEADING_NUMBER = '/^\s*(\d+(?:\.\d+)?)\s*[-–—.)_]?\s+/u';
	private const TITLE_SERIES_BOOK = '/^(.+?)\s*[-–—:]\s*(.+?),?\s+book\s+(\d+(?:\.\d+)?)\s*$/iu';
	private const FOLDER_SERIES_NUMBER = '/^(.+?)\s*\((.+?),?\s*#\s*(\d+(?:\.\d+)?)\)\s*$/u';
	private const AUTHOR_SERIES_FOLDER = '/^(.+?)\s+[-–—]\s+(.+)$/u';

	/**
	 * @param list<ScannedAudioFile> $files The audio files directly in $folderPath
	 * @return list<BookDraft>
	 */
	public function group(string $folderPath, array $files): array {
		$m4b = array_values(array_filter($files, fn (ScannedAudioFile $f) => $f->extension() === 'm4b'));
		$other = array_values(array_filter($files, fn (ScannedAudioFile $f) => $f->extension() !== 'm4b'));

		$books = [];

		// Some files all carry their first chapter's name as their title
		// ("Opening Credits"): without a part number, sharing it doesn't make
		// them one book
		$titleCount = [];
		foreach ($m4b as $file) {
			if ($this->partNumber($file) === PHP_INT_MAX) {
				$key = self::normalize($this->baseTitle($file));
				$titleCount[$key] = ($titleCount[$key] ?? 0) + 1;
			}
		}

		/** @var array<string, non-empty-list<ScannedAudioFile>> $parts */
		$parts = [];
		foreach ($m4b as $file) {
			$key = self::normalize($this->baseTitle($file));
			if ($this->partNumber($file) === PHP_INT_MAX && $titleCount[$key] > 1) {
				$key = 'file:' . self::normalize($file->stem());
			}
			$parts[$key][] = $file;
		}
		foreach ($parts as $key => $group) {
			usort($group, fn (ScannedAudioFile $a, ScannedAudioFile $b) => ($this->partNumber($a) <=> $this->partNumber($b)) ?: strnatcasecmp($a->name, $b->name));
			$books[] = $this->m4bBook($folderPath, $key, $group);
		}

		if ($other !== []) {
			usort($other, fn (ScannedAudioFile $a, ScannedAudioFile $b) => strnatcasecmp($a->name, $b->name));
			$books[] = $this->folderBook($folderPath, $other);
		}

		return $books;
	}

	/**
	 * @param non-empty-list<ScannedAudioFile> $parts In part order
	 */
	private function m4bBook(string $folderPath, string $key, array $parts): BookDraft {
		$first = $parts[0];
		$author = self::clean($first->albumArtist) ?? self::clean($first->artist);
		[$series, $seriesIndex] = $this->seriesFromTitle($first->title)
			?? $this->seriesFromAuthorFolder(basename($folderPath), $author, $first)
			?? [null, null];

		$title = self::clean($first->album);
		if ($title === null || ($series !== null && self::normalize($title) === self::normalize($series))) {
			$title = $this->baseTitle($first);
		}

		$chapters = [];
		$multipart = count($parts) > 1;
		foreach ($parts as $part) {
			$partChapters = $this->embeddedChapters($part);
			if (self::hasPlaceholderTitles($partChapters)) {
				$prefix = $multipart && $this->partNumber($part) !== PHP_INT_MAX
					? 'Part ' . $this->partNumber($part) . ' · '
					: 'Section ';
				$count = count($partChapters);
				foreach (array_keys($partChapters) as $i) {
					$partChapters[$i]['title'] = $prefix . ($i + 1) . ' of ' . $count;
				}
			}
			if ($partChapters === []) {
				$label = $multipart && $this->partNumber($part) !== PHP_INT_MAX
					? 'Part ' . $this->partNumber($part)
					: $title;
				$partChapters = [['title' => $label, 'path' => $part->path, 'startMs' => 0, 'durationMs' => self::ms($part->playtime)]];
			}
			array_push($chapters, ...$partChapters);
		}

		return new BookDraft(
			sourceKey: $folderPath . '|' . $key,
			folderPath: $folderPath,
			title: $title,
			author: $author,
			narrator: self::clean($first->composer),
			series: $series,
			seriesIndex: $seriesIndex,
			duration: (int)round(array_sum(array_map(fn (ScannedAudioFile $f) => $f->playtime, $parts))),
			mtime: max(array_map(fn (ScannedAudioFile $f) => $f->mtime, $parts)),
			coverPath: $first->path,
			chapters: $chapters,
		);
	}

	/**
	 * @param non-empty-list<ScannedAudioFile> $files In file order
	 */
	private function folderBook(string $folderPath, array $files): BookDraft {
		$first = $files[0];
		$folderName = basename($folderPath);
		$author = self::clean($first->albumArtist) ?? self::clean($first->artist);

		if (preg_match(self::FOLDER_SERIES_NUMBER, $folderName, $m)) {
			$title = trim($m[1]);
			$series = trim($m[2]);
			$seriesIndex = $m[3];
		} else {
			$title = self::clean($first->album) ?? $folderName;
			[$series, $seriesIndex] = $this->seriesFromAuthorFolder(basename(dirname($folderPath)), $author, null) ?? [null, null];
		}

		$chapters = array_map(fn (ScannedAudioFile $f) => [
			'title' => self::clean($f->title) ?? $f->stem(),
			'path' => $f->path,
			'startMs' => 0,
			'durationMs' => self::ms($f->playtime),
		], $files);

		return new BookDraft(
			sourceKey: $folderPath . '|',
			folderPath: $folderPath,
			title: $title,
			author: $author,
			narrator: self::clean($first->composer),
			series: $series,
			seriesIndex: $seriesIndex,
			duration: (int)round(array_sum(array_map(fn (ScannedAudioFile $f) => $f->playtime, $files))),
			mtime: max(array_map(fn (ScannedAudioFile $f) => $f->mtime, $files)),
			coverPath: $first->path,
			chapters: $chapters,
		);
	}

	/**
	 * @return list<array{title: string, path: string, startMs: int, durationMs: int}>
	 */
	private function embeddedChapters(ScannedAudioFile $file): array {
		$chapters = [];
		$count = count($file->chapters);
		foreach ($file->chapters as $i => $chapter) {
			$start = self::ms($chapter['timestamp']);
			$end = $i + 1 < $count ? self::ms($file->chapters[$i + 1]['timestamp']) : self::ms($file->playtime);
			$chapters[] = [
				'title' => trim($chapter['title']) !== '' ? trim($chapter['title']) : 'Chapter ' . ($i + 1),
				'path' => $file->path,
				'startMs' => $start,
				'durationMs' => max(0, $end - $start),
			];
		}
		return $chapters;
	}

	/**
	 * Some files carry markers named after the audio files they were joined
	 * from ("MISTBORN0102P01", "track_01"): positions, not chapter names.
	 *
	 * @param list<array{title: string, path: string, startMs: int, durationMs: int}> $chapters
	 */
	private static function hasPlaceholderTitles(array $chapters): bool {
		if ($chapters === []) {
			return false;
		}
		foreach ($chapters as $chapter) {
			if (!preg_match('/^[\p{L}\d_-]*\d+$/u', $chapter['title'])) {
				return false;
			}
		}
		return true;
	}

	/** The book title a file belongs to, without part suffix or leading number */
	private function baseTitle(ScannedAudioFile $file): string {
		$title = self::clean($file->title);
		if ($title !== null) {
			if (preg_match(self::TITLE_SERIES_BOOK, $title, $m)) {
				$title = trim($m[1]);
			}
			return trim((string)preg_replace(self::PART_SUFFIX, '', $title));
		}
		$stem = (string)preg_replace(self::LEADING_NUMBER, '', $file->stem());
		return trim((string)preg_replace(self::PART_SUFFIX, '', $stem));
	}

	private function partNumber(ScannedAudioFile $file): int {
		foreach ([self::clean($file->title), $file->stem()] as $candidate) {
			if ($candidate !== null && preg_match(self::PART_SUFFIX, $candidate, $m)) {
				return (int)$m[1];
			}
		}
		return PHP_INT_MAX;
	}

	/**
	 * @return array{0: string, 1: string}|null
	 */
	private function seriesFromTitle(?string $title): ?array {
		$title = self::clean($title);
		if ($title !== null && preg_match(self::TITLE_SERIES_BOOK, $title, $m)) {
			return [trim($m[2]), $m[3]];
		}
		return null;
	}

	/**
	 * A folder named "Author - Series" holding several books; the leading number
	 * of a book's file name is its place in the series.
	 *
	 * @return array{0: string, 1: string|null}|null
	 */
	private function seriesFromAuthorFolder(string $folderName, ?string $author, ?ScannedAudioFile $file): ?array {
		if ($author === null || !preg_match(self::AUTHOR_SERIES_FOLDER, $folderName, $m)) {
			return null;
		}
		// "J. K. Rowling" names the same author as "J.K. Rowling"
		if (self::bare($m[1]) !== self::bare($author)) {
			return null;
		}
		$index = null;
		if ($file !== null && preg_match(self::LEADING_NUMBER, $file->stem(), $n)) {
			// "08" -> "8", "1.5" stays "1.5"
			$index = (string)(float)$n[1];
		}
		return [trim($m[2]), $index];
	}

	private static function ms(float $seconds): int {
		return (int)round($seconds * 1000.0);
	}

	private static function clean(?string $value): ?string {
		if ($value === null) {
			return null;
		}
		$value = trim($value);
		return $value === '' ? null : $value;
	}

	/** Letters and digits only, lower case */
	private static function bare(string $value): string {
		return mb_strtolower((string)preg_replace('/[^\p{L}\p{N}]+/u', '', $value));
	}

	private static function normalize(string $value): string {
		$value = str_replace(['–', '—'], '-', $value);
		return mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $value)));
	}
}
