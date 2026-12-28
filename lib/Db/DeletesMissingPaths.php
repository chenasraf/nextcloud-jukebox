<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * For mappers of tables with `user_id` and `path` columns that mirror files in
 * a user's folder.
 *
 * @psalm-require-extends \OCP\AppFramework\Db\QBMapper
 */
trait DeletesMissingPaths {
	/**
	 * Delete a user's rows whose path is not among the ones a scan just found.
	 *
	 * @param list<string> $seenPaths Every path found by the scan
	 * @return int Number of rows deleted
	 */
	public function deleteMissing(string $userId, array $seenPaths): int {
		$seen = array_flip($seenPaths);

		$select = $this->db->getQueryBuilder();
		$select->select('id', 'path')
			->from($this->getTableName())
			->where($select->expr()->eq('user_id', $select->createNamedParameter($userId)));
		$result = $select->executeQuery();

		$missing = [];
		while ($row = $result->fetch()) {
			if (!isset($seen[(string)$row['path']])) {
				$missing[] = (int)$row['id'];
			}
		}
		$result->closeCursor();

		// Chunked to stay under the bound-parameter limits of every supported database
		$deleted = 0;
		foreach (array_chunk($missing, 1000) as $ids) {
			$delete = $this->db->getQueryBuilder();
			$delete->delete($this->getTableName())
				->where($delete->expr()->in('id', $delete->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)));
			$deleted += $delete->executeStatement();
		}

		return $deleted;
	}
}
