<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use OCP\AppFramework\Db\Entity;

/**
 * A place marked in a book: a file and a position in it, with an optional note.
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method int getBookId()
 * @method void setBookId(int $bookId)
 * @method int getFileIndex()
 * @method void setFileIndex(int $fileIndex)
 * @method int getPositionMs()
 * @method void setPositionMs(int $positionMs)
 * @method string|null getNote()
 * @method void setNote(?string $note)
 * @method int getCreated()
 * @method void setCreated(int $created)
 */
class BookBookmark extends Entity {
	protected string $userId = '';
	protected int $bookId = 0;
	protected int $fileIndex = 0;
	protected int $positionMs = 0;
	protected ?string $note = null;
	protected int $created = 0;

	public function __construct() {
		$this->addType('userId', 'string');
		$this->addType('bookId', 'integer');
		$this->addType('fileIndex', 'integer');
		$this->addType('positionMs', 'integer');
		$this->addType('note', 'string');
		$this->addType('created', 'integer');
	}
}
