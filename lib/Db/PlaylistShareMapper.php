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
 * @template-extends QBMapper<PlaylistShare>
 */
class PlaylistShareMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Application::tableName('playlist_shares'), PlaylistShare::class);
	}

	/**
	 * @return list<PlaylistShare>
	 */
	public function findForPlaylist(int $playlistId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('playlist_id', $qb->createNamedParameter($playlistId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		return array_values($this->findEntities($qb));
	}

	/**
	 * Ids of the playlists shared with the user, directly or through one of
	 * their groups
	 *
	 * @param list<string> $groupIds
	 * @return list<int>
	 */
	public function playlistIdsFor(string $userId, array $groupIds): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('playlist_id')->from($this->getTableName())
			->where($qb->expr()->andX(
				$qb->expr()->eq('share_type', $qb->createNamedParameter(PlaylistShare::USER)),
				$qb->expr()->eq('share_with', $qb->createNamedParameter($userId)),
			));
		if ($groupIds !== []) {
			$qb->orWhere($qb->expr()->andX(
				$qb->expr()->eq('share_type', $qb->createNamedParameter(PlaylistShare::GROUP)),
				$qb->expr()->in('share_with', $qb->createNamedParameter($groupIds, IQueryBuilder::PARAM_STR_ARRAY)),
			));
		}
		$result = $qb->executeQuery();
		$ids = [];
		while (($id = $result->fetchOne()) !== false) {
			$ids[] = (int)$id;
		}
		$result->closeCursor();
		return $ids;
	}

	public function deleteForPlaylist(int $playlistId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('playlist_id', $qb->createNamedParameter($playlistId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	/**
	 * When a user or group is deleted
	 */
	public function deleteFor(string $type, string $with): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('share_type', $qb->createNamedParameter($type)))
			->andWhere($qb->expr()->eq('share_with', $qb->createNamedParameter($with)))
			->executeStatement();
	}
}
