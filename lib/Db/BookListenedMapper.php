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
 * @template-extends QBMapper<BookListened>
 */
class BookListenedMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Application::tableName('book_listened'), BookListened::class);
	}

	/**
	 * @return list<int> The places of the chapters listened to, in order
	 */
	public function positions(string $userId, int $bookId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('position')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('book_id', $qb->createNamedParameter($bookId, IQueryBuilder::PARAM_INT)))
			->orderBy('position', 'ASC');
		$result = $qb->executeQuery();
		$positions = [];
		while (($value = $result->fetchOne()) !== false) {
			$positions[] = (int)$value;
		}
		$result->closeCursor();
		return $positions;
	}

	/**
	 * @param list<int> $positions
	 */
	public function mark(string $userId, int $bookId, array $positions, int $now): void {
		$new = array_diff(array_unique($positions), $this->positions($userId, $bookId));
		foreach ($new as $position) {
			$listened = new BookListened();
			$listened->setUserId($userId);
			$listened->setBookId($bookId);
			// Entity skips a setter that matches the default, leaving chapter 0 to the column's default of 0
			$listened->setPosition($position);
			$listened->setListenedAt($now);
			$this->insert($listened);
		}
	}

	public function unmark(string $userId, int $bookId, int $position): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('book_id', $qb->createNamedParameter($bookId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('position', $qb->createNamedParameter($position, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	public function deleteByBookId(int $bookId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('book_id', $qb->createNamedParameter($bookId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}
}
