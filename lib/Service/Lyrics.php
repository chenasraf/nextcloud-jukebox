<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

/**
 * Song lyrics, plain or time-stamped in the LRC format
 * (`[01:23.45]A line`), which sidecar .lrc files and some embedded tags use.
 *
 * @psalm-type LyricsLine = array{time: ?int, text: string}
 */
final class Lyrics {
	private const TIMESTAMP = '/\[(\d{1,3}):(\d{1,2})(?:[.:](\d{1,3}))?\]/';

	/**
	 * @return array{synced: bool, lines: list<LyricsLine>}|null Lines with their
	 *                                                           start in ms when synced; null when there are no words
	 */
	public static function parse(string $text): ?array {
		$text = str_replace(["\r\n", "\r"], "\n", $text);
		$text = (string)preg_replace('/^\xEF\xBB\xBF/', '', $text);

		$offset = 0;
		if (preg_match('/^\[offset:\s*([+-]?\d+)\s*\]/mi', $text, $m) === 1) {
			// A positive offset shows the lines earlier
			$offset = (int)$m[1];
		}

		$synced = [];
		$plain = [];
		foreach (explode("\n", $text) as $line) {
			if (preg_match_all(self::TIMESTAMP, $line, $stamps, PREG_SET_ORDER) > 0) {
				$words = trim((string)preg_replace(self::TIMESTAMP, '', $line));
				foreach ($stamps as $stamp) {
					$fraction = $stamp[3] ?? '';
					$ms = $fraction === '' ? 0 : (int)str_pad($fraction, 3, '0');
					$time = ((int)$stamp[1] * 60 + (int)$stamp[2]) * 1000 + $ms - $offset;
					$synced[] = ['time' => max(0, $time), 'text' => $words];
				}
				continue;
			}
			// Tags such as [ar:Artist] or [length:3:20] carry no words
			if (preg_match('/^\s*\[[a-z#]+:[^\]]*\]\s*$/i', $line) === 1) {
				continue;
			}
			$plain[] = ['time' => null, 'text' => trim($line)];
		}

		if ($synced !== []) {
			usort($synced, fn (array $a, array $b) => $a['time'] <=> $b['time']);
			return ['synced' => true, 'lines' => $synced];
		}

		// Drop blank lines at either end; keep the ones between verses
		while ($plain !== [] && $plain[0]['text'] === '') {
			array_shift($plain);
		}
		while ($plain !== [] && $plain[count($plain) - 1]['text'] === '') {
			array_pop($plain);
		}
		return $plain === [] ? null : ['synced' => false, 'lines' => array_values($plain)];
	}
}
