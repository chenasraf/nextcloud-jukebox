<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service\Audiobook;

/**
 * A book as the grouper sees it, before it is saved.
 */
final class BookDraft {
	/**
	 * @param list<array{title: string, path: string, startMs: int, durationMs: int}> $chapters In reading order
	 * @param string $coverPath The file whose embedded picture is the cover
	 */
	public function __construct(
		public readonly string $sourceKey,
		public readonly string $folderPath,
		public readonly string $title,
		public readonly ?string $author,
		public readonly ?string $narrator,
		public readonly ?string $series,
		public readonly ?string $seriesIndex,
		public readonly int $duration,
		public readonly int $mtime,
		public readonly string $coverPath,
		public readonly array $chapters,
	) {
	}
}
