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
 * @template-extends QBMapper<PlaylistItem>
 */
class PlaylistItemMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Application::tableName('playlist_items'), PlaylistItem::class);
	}

	/**
	 * @return list<PlaylistItem> In playlist order
	 */
	public function findForPlaylist(int $playlistId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('playlist_id', $qb->createNamedParameter($playlistId, IQueryBuilder::PARAM_INT)))
			->orderBy('position', 'ASC')
			->addOrderBy('id', 'ASC');
		return array_values($this->findEntities($qb));
	}

	/**
	 * A playlist's first items, in order
	 *
	 * @return list<PlaylistItem>
	 */
	public function findFirstForPlaylist(int $playlistId, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('playlist_id', $qb->createNamedParameter($playlistId, IQueryBuilder::PARAM_INT)))
			->orderBy('position', 'ASC')
			->addOrderBy('id', 'ASC')
			->setMaxResults($limit);
		return array_values($this->findEntities($qb));
	}

	/**
	 * Item counts per playlist
	 *
	 * @param list<int> $playlistIds
	 * @return array<int, int>
	 */
	public function countFor(array $playlistIds): array {
		if ($playlistIds === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('playlist_id')
			->selectAlias($qb->func()->count('id'), 'items')
			->from($this->getTableName())
			->where($qb->expr()->in('playlist_id', $qb->createNamedParameter($playlistIds, IQueryBuilder::PARAM_INT_ARRAY)))
			->groupBy('playlist_id');
		$result = $qb->executeQuery();
		$counts = [];
		while (($row = $result->fetch()) !== false) {
			$counts[(int)$row['playlist_id']] = (int)$row['items'];
		}
		$result->closeCursor();
		return $counts;
	}

	public function nextPosition(int $playlistId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->max('position'))
			->from($this->getTableName())
			->where($qb->expr()->eq('playlist_id', $qb->createNamedParameter($playlistId, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$max = $result->fetchOne();
		$result->closeCursor();
		return $max === null || $max === false ? 0 : (int)$max + 1;
	}

	/**
	 * Takes something out of every playlist it's in, when it's gone
	 */
	public function deleteMedia(string $type, string $mediaId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('media_type', $qb->createNamedParameter($type)))
			->andWhere($qb->expr()->eq('media_id', $qb->createNamedParameter($mediaId)))
			->executeStatement();
	}

	public function deleteForPlaylist(int $playlistId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('playlist_id', $qb->createNamedParameter($playlistId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}
}
