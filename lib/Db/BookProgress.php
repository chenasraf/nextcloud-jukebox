<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Where a user is in a book: a file and a position in it, plus the same point
 * measured from the start of the book.
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method int getBookId()
 * @method void setBookId(int $bookId)
 * @method int getFileIndex()
 * @method void setFileIndex(int $fileIndex)
 * @method int getPositionMs()
 * @method void setPositionMs(int $positionMs)
 * @method int getBookPositionMs()
 * @method void setBookPositionMs(int $bookPositionMs)
 * @method int getUpdated()
 * @method void setUpdated(int $updated)
 */
class BookProgress extends Entity {
	protected string $userId = '';
	protected int $bookId = 0;
	protected int $fileIndex = 0;
	protected int $positionMs = 0;
	protected int $bookPositionMs = 0;
	protected int $updated = 0;

	public function __construct() {
		$this->addType('userId', 'string');
		$this->addType('bookId', 'integer');
		$this->addType('fileIndex', 'integer');
		$this->addType('positionMs', 'integer');
		$this->addType('bookPositionMs', 'integer');
		$this->addType('updated', 'integer');
	}
}
