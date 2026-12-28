<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

/**
 * The rules of a smart playlist, cleaned of anything it can't use.
 *
 * @psalm-type SmartRules = array{
 *   type: 'track'|'podcast'|'video',
 *   genre: ?string,
 *   artist: ?string,
 *   yearFrom: ?int,
 *   yearTo: ?int,
 *   addedWithinDays: ?int,
 *   unplayedOnly: bool,
 *   sort: 'newest'|'title'|'random',
 *   limit: int,
 * }
 */
final class SmartPlaylistRules {
	public const TYPES = ['track', 'podcast', 'video'];
	public const SORTS = ['newest', 'title', 'random'];
	public const MAX_LIMIT = 500;

	/**
	 * @param array<array-key, mixed> $input
	 * @return SmartRules
	 */
	public static function clean(array $input): array {
		$type = match ($input['type'] ?? null) {
			'podcast' => 'podcast',
			'video' => 'video',
			default => 'track',
		};
		$sort = match ($input['sort'] ?? null) {
			'title' => 'title',
			'random' => 'random',
			default => 'newest',
		};
		$yearFrom = self::positiveInt($input['yearFrom'] ?? null, 9999);
		$yearTo = self::positiveInt($input['yearTo'] ?? null, 9999);
		if ($yearFrom !== null && $yearTo !== null && $yearFrom > $yearTo) {
			[$yearFrom, $yearTo] = [$yearTo, $yearFrom];
		}
		return [
			'type' => $type,
			'genre' => self::text($input['genre'] ?? null),
			// Only songs have artists
			'artist' => $type === 'track' ? self::text($input['artist'] ?? null) : null,
			// Episodes have no year
			'yearFrom' => $type === 'podcast' ? null : $yearFrom,
			'yearTo' => $type === 'podcast' ? null : $yearTo,
			'addedWithinDays' => self::positiveInt($input['addedWithinDays'] ?? null, 3650),
			// Only episodes are marked played
			'unplayedOnly' => $type === 'podcast' && ($input['unplayedOnly'] ?? false) === true,
			'sort' => $sort,
			'limit' => self::positiveInt($input['limit'] ?? null, self::MAX_LIMIT) ?? 100,
		];
	}

	private static function text(mixed $value): ?string {
		if (!is_string($value)) {
			return null;
		}
		$value = trim(mb_substr($value, 0, 100));
		return $value === '' ? null : $value;
	}

	private static function positiveInt(mixed $value, int $max): ?int {
		if (is_string($value) && is_numeric($value)) {
			$value = (int)$value;
		}
		return is_int($value) && $value > 0 ? min($value, $max) : null;
	}
}
