<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use OCP\AppFramework\Db\Entity;

/**
 * A chapter of a book a user has listened to, by its place in the book
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method int getBookId()
 * @method void setBookId(int $bookId)
 * @method int getPosition()
 * @method void setPosition(int $position)
 * @method int getListenedAt()
 * @method void setListenedAt(int $time)
 */
class BookListened extends Entity {
	protected string $userId = '';
	protected int $bookId = 0;
	protected int $position = 0;
	protected int $listenedAt = 0;

	public function __construct() {
		$this->addType('userId', 'string');
		$this->addType('bookId', 'integer');
		$this->addType('position', 'integer');
		$this->addType('listenedAt', 'integer');
	}
}
