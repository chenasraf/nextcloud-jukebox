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
 * @template-extends QBMapper<BookProgress>
 */
class BookProgressMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Application::tableName('book_progress'), BookProgress::class);
	}

	public function findForBook(string $userId, int $bookId): ?BookProgress {
		return $this->findForBooks($userId, [$bookId])[$bookId] ?? null;
	}

	/**
	 * @param list<int> $bookIds
	 * @return array<int, BookProgress> By book id; books never started are absent
	 */
	public function findForBooks(string $userId, array $bookIds): array {
		$found = [];
		foreach (array_chunk($bookIds, 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from($this->getTableName())
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->in('book_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			foreach ($this->findEntities($qb) as $progress) {
				$found[$progress->getBookId()] = $progress;
			}
		}
		return $found;
	}

	public function save(string $userId, int $bookId, int $fileIndex, int $positionMs, int $bookPositionMs, int $now): BookProgress {
		$progress = $this->findForBook($userId, $bookId);
		$isNew = $progress === null;
		if ($progress === null) {
			$progress = new BookProgress();
			$progress->setUserId($userId);
			$progress->setBookId($bookId);
		}
		// Entity skips setters that match the current value, so a new row would
		// omit zero columns; the table defaults them to 0, which is the same value.
		$progress->setFileIndex($fileIndex);
		$progress->setPositionMs($positionMs);
		$progress->setBookPositionMs($bookPositionMs);
		$progress->setUpdated($now);
		return $isNew ? $this->insert($progress) : $this->update($progress);
	}

	public function deleteByBookId(int $bookId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('book_id', $qb->createNamedParameter($bookId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}
}
