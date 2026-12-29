<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use OCA\Jukebox\AppInfo\Application;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<Book>
 */
class BookMapper extends QBMapper {
	public function __construct(
		IDBConnection $db,
		private BookChapterMapper $chapters,
		private BookProgressMapper $progress,
		private BookBookmarkMapper $bookmarks,
		private BookListenedMapper $listened,
	) {
		parent::__construct($db, Application::tableName('books'), Book::class);
	}

	public function find(string $userId, int $id): Book {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		return $this->findEntity($qb);
	}

	/**
	 * @return list<Book>
	 */
	public function findByUserId(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('title', 'ASC');
		return array_values($this->findEntities($qb));
	}

	public function findBySourceHash(string $userId, string $sourceHash): ?Book {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('source_hash', $qb->createNamedParameter($sourceHash)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	public function deleteWithChapters(Book $book): void {
		$this->chapters->deleteByBookId($book->getId());
		$this->progress->deleteByBookId($book->getId());
		$this->bookmarks->deleteByBookId($book->getId());
		$this->listened->deleteByBookId($book->getId());
		$this->delete($book);
	}

	/**
	 * Delete a user's books whose source a scan no longer found.
	 *
	 * @param list<string> $seenSourceHashes
	 * @return int Number of books deleted
	 */
	public function deleteMissing(string $userId, array $seenSourceHashes): int {
		$seen = array_flip($seenSourceHashes);
		$deleted = 0;
		foreach ($this->findByUserId($userId) as $book) {
			if (!isset($seen[$book->getSourceHash()])) {
				$this->deleteWithChapters($book);
				$deleted++;
			}
		}
		return $deleted;
	}
}
