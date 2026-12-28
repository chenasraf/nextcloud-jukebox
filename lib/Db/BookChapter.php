<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * A chapter of a book: a span of one file. A single .m4b holds many chapters;
 * a folder book has one chapter per file.
 *
 * @method int getBookId()
 * @method void setBookId(int $bookId)
 * @method int getPosition()
 * @method void setPosition(int $position)
 * @method string|null getTitle()
 * @method void setTitle(?string $title)
 * @method string getPath()
 * @method void setPath(string $path)
 * @method int getStartMs()
 * @method void setStartMs(int $startMs)
 * @method int getDurationMs()
 * @method void setDurationMs(int $durationMs)
 */
class BookChapter extends Entity implements JsonSerializable {
	protected int $bookId = 0;
	protected int $position = 0;
	protected ?string $title = null;
	protected string $path = '';
	protected int $startMs = 0;
	protected int $durationMs = 0;

	public function __construct() {
		$this->addType('bookId', 'integer');
		$this->addType('position', 'integer');
		$this->addType('title', 'string');
		$this->addType('path', 'string');
		$this->addType('startMs', 'integer');
		$this->addType('durationMs', 'integer');
	}

	/**
	 * @return array{id: int, position: int, title: string|null, startMs: int, durationMs: int}
	 */
	#[\Override]
	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'position' => $this->position,
			'title' => $this->title,
			'startMs' => $this->startMs,
			'durationMs' => $this->durationMs,
		];
	}
}
