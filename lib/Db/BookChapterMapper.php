<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use OCA\Jukebox\AppInfo\Application;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<BookChapter>
 */
class BookChapterMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Application::tableName('book_chapters'), BookChapter::class);
	}

	/**
	 * @return list<BookChapter> In reading order
	 */
	public function findByBookId(int $bookId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('book_id', $qb->createNamedParameter($bookId, IQueryBuilder::PARAM_INT)))
			->orderBy('position', 'ASC');
		return array_values($this->findEntities($qb));
	}

	/**
	 * A rescan rebuilds a book's chapters as a whole: chapter boundaries can
	 * change with every edit to the files.
	 *
	 * @param list<BookChapter> $chapters
	 */
	public function replaceForBook(int $bookId, array $chapters): void {
		$this->deleteByBookId($bookId);
		foreach ($chapters as $chapter) {
			$chapter->setBookId($bookId);
			$this->insert($chapter);
		}
	}

	public function deleteByBookId(int $bookId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('book_id', $qb->createNamedParameter($bookId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}
}
