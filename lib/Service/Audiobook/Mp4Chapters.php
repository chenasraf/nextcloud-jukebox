<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service\Audiobook;

/**
 * Reads chapters kept as a QuickTime text track, the way Apple and Audible
 * write them in .m4b files. getID3 finds those only when the titles sit at the
 * very start of the media data, which most files don't do.
 *
 * Walks the atom tree by seeking, so only the chapter track's small tables are
 * read, never the audio or its sample tables.
 */
final class Mp4Chapters {
	/** Containers on the way to a track's sample tables */
	private const CONTAINERS = ['moov', 'trak', 'mdia', 'minf', 'stbl', 'tref'];
	/** Atoms read whole; anything bigger is skipped */
	private const LEAVES = ['tkhd', 'hdlr', 'mdhd', 'stts', 'stsz', 'stsc', 'stco', 'co64', 'chap'];
	private const MAX_LEAF = 4 * 1024 * 1024;
	private const MAX_TITLE = 1024;

	/**
	 * @param resource $handle A seekable stream of the whole file, left open
	 * @return list<array{timestamp: float, title: string}> Start in seconds, in order
	 */
	public function read($handle, int $size): array {
		try {
			$tracks = [];
			$chapterIds = [];
			$this->walk($handle, 0, $size, [], $tracks, $chapterIds);
			return $this->chaptersOf($handle, $this->chapterTrack($tracks, $chapterIds));
		} catch (\Throwable) {
			return [];
		}
	}

	/**
	 * @param resource $handle
	 * @param list<string> $parents Atom names from the top down
	 * @param array<int, array<string, string>> $tracks Leaf atoms of each track, in file order
	 * @param list<int> $chapterIds Tracks named by a 'chap' reference
	 */
	private function walk($handle, int $start, int $end, array $parents, array &$tracks, array &$chapterIds): void {
		$offset = $start;
		while ($offset + 8 <= $end) {
			fseek($handle, $offset);
			$header = fread($handle, 8);
			if ($header === false || strlen($header) < 8) {
				return;
			}
			$atomSize = self::u32($header, 0);
			$name = substr($header, 4, 4);
			$headerSize = 8;
			if ($atomSize === 1) {
				$large = fread($handle, 8);
				if ($large === false || strlen($large) < 8) {
					return;
				}
				$atomSize = self::u64($large, 0);
				$headerSize = 16;
			} elseif ($atomSize === 0) {
				$atomSize = $end - $offset;
			}
			if ($atomSize < $headerSize || $offset + $atomSize > $end) {
				return;
			}

			$bodyStart = $offset + $headerSize;
			$bodySize = $atomSize - $headerSize;
			if (in_array($name, self::CONTAINERS, true)) {
				if ($name === 'trak') {
					$tracks[] = [];
				}
				$this->walk($handle, $bodyStart, $bodyStart + $bodySize, [...$parents, $name], $tracks, $chapterIds);
			} elseif (in_array($name, self::LEAVES, true) && $tracks !== [] && in_array('trak', $parents, true) && $bodySize <= self::MAX_LEAF
				// The audio's sample tables run to megabytes: only a text track's are wanted,
				// and a track's handler comes before its tables
				&& (!in_array('stbl', $parents, true) || $this->isText($tracks[array_key_last($tracks)]))) {
				$body = $bodySize > 0 ? fread($handle, $bodySize) : '';
				if ($body === false || strlen($body) < $bodySize) {
					return;
				}
				if ($name === 'chap') {
					for ($i = 0; $i + 4 <= strlen($body); $i += 4) {
						$chapterIds[] = self::u32($body, $i);
					}
				} else {
					$tracks[array_key_last($tracks)][$name] = $body;
				}
			}
			$offset += $atomSize;
		}
	}

	/**
	 * The track a 'chap' reference names, or else the first text track
	 *
	 * @param array<int, array<string, string>> $tracks
	 * @param list<int> $chapterIds
	 * @return array<string, string>|null
	 */
	private function chapterTrack(array $tracks, array $chapterIds): ?array {
		$textTracks = array_values(array_filter($tracks, fn (array $t) => $this->isText($t)));
		foreach ($textTracks as $track) {
			if (isset($track['tkhd']) && in_array($this->trackId($track['tkhd']), $chapterIds, true)) {
				return $track;
			}
		}
		return $textTracks[0] ?? null;
	}

	/** @param array<string, string> $track */
	private function isText(array $track): bool {
		return isset($track['hdlr']) && substr($track['hdlr'], 8, 4) === 'text';
	}

	private function trackId(string $tkhd): int {
		// Version 1 headers carry 64-bit creation and modification times
		return ord($tkhd[0]) === 1 ? self::u32($tkhd, 20) : self::u32($tkhd, 12);
	}

	/**
	 * @param resource $handle
	 * @param array<string, string>|null $track
	 * @return list<array{timestamp: float, title: string}>
	 */
	private function chaptersOf($handle, ?array $track): array {
		if ($track === null || !isset($track['mdhd'], $track['stts'], $track['stsz'], $track['stsc'])) {
			return [];
		}
		$timescale = ord($track['mdhd'][0]) === 1 ? self::u32($track['mdhd'], 20) : self::u32($track['mdhd'], 12);
		if ($timescale <= 0) {
			return [];
		}

		$durations = [];
		$stts = $track['stts'];
		for ($i = 0, $n = self::u32($stts, 4); $i < $n && 16 + $i * 8 <= strlen($stts); $i++) {
			$count = self::u32($stts, 8 + $i * 8);
			$delta = self::u32($stts, 12 + $i * 8);
			for ($j = 0; $j < $count && count($durations) < 10000; $j++) {
				$durations[] = $delta;
			}
		}

		$stsz = $track['stsz'];
		$uniform = self::u32($stsz, 4);
		$sampleCount = self::u32($stsz, 8);
		$sizes = [];
		for ($i = 0; $i < $sampleCount && $i < 10000; $i++) {
			$sizes[] = $uniform !== 0 ? $uniform : self::u32($stsz, 12 + $i * 4);
		}

		$chunkOffsets = [];
		if (isset($track['co64'])) {
			for ($i = 0, $n = self::u32($track['co64'], 4); $i < $n && 16 + $i * 8 <= strlen($track['co64']); $i++) {
				$chunkOffsets[] = self::u64($track['co64'], 8 + $i * 8);
			}
		} elseif (isset($track['stco'])) {
			for ($i = 0, $n = self::u32($track['stco'], 4); $i < $n && 12 + $i * 4 <= strlen($track['stco']); $i++) {
				$chunkOffsets[] = self::u32($track['stco'], 8 + $i * 4);
			}
		}

		// Which chunk each sample sits in, and where in it
		$stsc = $track['stsc'];
		$runs = [];
		for ($i = 0, $n = self::u32($stsc, 4); $i < $n && 20 + $i * 12 <= strlen($stsc); $i++) {
			$runs[] = [self::u32($stsc, 8 + $i * 12), self::u32($stsc, 12 + $i * 12)];
		}
		$sampleOffsets = [];
		foreach ($chunkOffsets as $chunkIndex => $chunkOffset) {
			$perChunk = 0;
			foreach ($runs as [$firstChunk, $samples]) {
				if ($firstChunk <= $chunkIndex + 1) {
					$perChunk = $samples;
				}
			}
			$offset = $chunkOffset;
			for ($j = 0; $j < $perChunk && count($sampleOffsets) < count($sizes); $j++) {
				$sampleOffsets[] = $offset;
				$offset += $sizes[count($sampleOffsets) - 1];
			}
		}

		$chapters = [];
		$time = 0;
		foreach ($sampleOffsets as $i => $offset) {
			$chapters[] = ['timestamp' => $time / $timescale, 'title' => $this->title($handle, $offset, $sizes[$i])];
			$time += $durations[$i] ?? 0;
		}
		return $chapters;
	}

	/**
	 * A text sample: a 16-bit length, then the text, UTF-8 unless it starts with a UTF-16 mark
	 *
	 * @param resource $handle
	 */
	private function title($handle, int $offset, int $size): string {
		if ($size < 2) {
			return '';
		}
		fseek($handle, $offset);
		$sample = fread($handle, min($size, self::MAX_TITLE + 2));
		if ($sample === false || strlen($sample) < 2) {
			return '';
		}
		$text = substr($sample, 2, min(self::u16($sample, 0), strlen($sample) - 2));
		if (str_starts_with($text, "\xFE\xFF")) {
			$text = (string)mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16BE');
		} elseif (str_starts_with($text, "\xFF\xFE")) {
			$text = (string)mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16LE');
		}
		return trim(mb_scrub($text, 'UTF-8'));
	}

	private static function u16(string $data, int $at): int {
		return unpack('n', substr($data, $at, 2))[1] ?? 0;
	}

	private static function u32(string $data, int $at): int {
		return strlen($data) >= $at + 4 ? (unpack('N', substr($data, $at, 4))[1] ?? 0) : 0;
	}

	private static function u64(string $data, int $at): int {
		return strlen($data) >= $at + 8 ? (unpack('J', substr($data, $at, 8))[1] ?? 0) : 0;
	}
}
