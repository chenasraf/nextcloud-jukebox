<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Dav;

use OCA\Jukebox\Db\Playlist;
use Sabre\DAV\File;

/**
 * One playlist as a read-only M3U8 file, written out when it's read. A smart
 * playlist changes with the library, so its contents are never stored.
 */
class PlaylistFile extends File {
	private ?string $content = null;

	/**
	 * @param \Closure(): string $build
	 */
	public function __construct(
		private string $name,
		private Playlist $playlist,
		private \Closure $build,
	) {
	}

	#[\Override]
	public function getName() {
		return $this->name;
	}

	#[\Override]
	public function get() {
		return $this->content();
	}

	#[\Override]
	public function getSize() {
		return strlen($this->content());
	}

	#[\Override]
	public function getContentType() {
		return 'audio/x-mpegurl; charset=utf-8';
	}

	#[\Override]
	public function getETag() {
		return '"' . hash('xxh3', $this->content()) . '"';
	}

	#[\Override]
	public function getLastModified() {
		return $this->playlist->getUpdated();
	}

	private function content(): string {
		return $this->content ??= ($this->build)();
	}
}
