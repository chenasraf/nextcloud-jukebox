<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service\Audiobook;

/**
 * What the scanner learned about one audio file in an audiobook folder.
 */
final class ScannedAudioFile {
	/**
	 * @param list<array{timestamp: float, title: string}> $chapters Embedded chapters, start in seconds
	 */
	public function __construct(
		public readonly string $path,
		public readonly string $name,
		public readonly int $mtime,
		public readonly ?string $title = null,
		public readonly ?string $album = null,
		public readonly ?string $artist = null,
		public readonly ?string $albumArtist = null,
		public readonly ?string $composer = null,
		public readonly float $playtime = 0.0,
		public readonly array $chapters = [],
	) {
	}

	public function extension(): string {
		return strtolower(pathinfo($this->name, PATHINFO_EXTENSION));
	}

	/** The file name without extension */
	public function stem(): string {
		return pathinfo($this->name, PATHINFO_FILENAME);
	}
}
