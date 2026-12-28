<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

/**
 * Reads track tags out of getID3's analysis, whatever the file's format.
 *
 * getID3 keeps each format's tags under its own key (id3v2, vorbiscomment,
 * quicktime, asf…) with that format's names, and merges them all into
 * `comments` under common names. ID3v2 is read first so MP3s keep the values
 * they always had; the merged comments cover FLAC, Ogg, M4A and the rest.
 */
final class TrackTags {
	/**
	 * @param array<array-key, mixed> $info getID3 analysis
	 */
	public function __construct(
		private array $info,
	) {
	}

	/**
	 * The first embedded picture's bytes
	 */
	public function picture(): ?string {
		/** @var mixed $data getID3 gives no types */
		$data = $this->info['comments']['picture'][0]['data'] ?? null;
		return is_string($data) && $data !== '' ? $data : null;
	}

	public function text(string ...$names): ?string {
		foreach (['id3v2', 'vorbiscomment', 'quicktime', 'asf', 'ape', 'id3v1'] as $format) {
			foreach ($names as $name) {
				$value = self::first($this->info['tags'][$format][$name] ?? null);
				if ($value !== null) {
					return $value;
				}
			}
		}
		foreach ($names as $name) {
			$value = self::first($this->info['comments'][$name] ?? null);
			if ($value !== null) {
				return $value;
			}
		}
		return null;
	}

	public function trackNumber(): ?int {
		return self::position($this->text('track_number', 'tracknumber', 'track'));
	}

	public function discNumber(): ?int {
		return self::position($this->text('part_of_a_set', 'discnumber', 'disc_number', 'disk_number', 'disc', 'WM/PartOfSet'));
	}

	/**
	 * Lyrics embedded in the tags (ID3v2 USLT, Vorbis and MP4 lyrics), plain or LRC
	 */
	public function lyrics(): ?string {
		return $this->text('unsynchronised_lyric', 'unsyncedlyrics', 'lyrics', 'LYRICS', 'WM/Lyrics');
	}

	/**
	 * ReplayGain adjustment in dB for the track or its album, as getID3 read it
	 * from the format's own tags, else from a REPLAYGAIN_*_GAIN text tag
	 *
	 * @param 'track'|'album' $kind
	 */
	public function replayGain(string $kind): ?float {
		/** @var mixed $adjustment */
		$adjustment = $this->info['replay_gain'][$kind]['adjustment'] ?? null;
		if (is_int($adjustment) || is_float($adjustment)) {
			return round((float)$adjustment, 2);
		}
		$text = $this->text('replaygain_' . $kind . '_gain', 'REPLAYGAIN_' . strtoupper($kind) . '_GAIN');
		if ($text === null || preg_match('/^\s*([+-]?\d+(?:\.\d+)?)/', $text, $m) !== 1) {
			return null;
		}
		return round((float)$m[1], 2);
	}

	/**
	 * The number in a position tag: "3", "3/12" or "03" are all 3
	 */
	public static function position(?string $value): ?int {
		if ($value === null || preg_match('/^\s*0*(\d+)/', $value, $m) !== 1) {
			return null;
		}
		$number = (int)$m[1];
		return $number > 0 ? $number : null;
	}

	private static function first(mixed $value): ?string {
		if (is_array($value)) {
			/** @var mixed $value */
			$value = reset($value);
		}
		if (is_int($value) || is_float($value)) {
			return (string)$value;
		}
		if (!is_string($value)) {
			return null;
		}
		$value = trim($value);
		return $value === '' ? null : $value;
	}
}
