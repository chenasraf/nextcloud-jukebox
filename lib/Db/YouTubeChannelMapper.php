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
 * @template-extends QBMapper<YouTubeChannel>
 */
class YouTubeChannelMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Application::tableName('youtube_channels'), YouTubeChannel::class);
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function find(string $userId, int $id): YouTubeChannel {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		return $this->findEntity($qb);
	}

	public function findByChannelId(string $userId, string $channelId): ?YouTubeChannel {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('channel_id', $qb->createNamedParameter($channelId)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * @return list<YouTubeChannel> By title
	 */
	public function findAll(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('title', 'ASC');
		return array_values($this->findEntities($qb));
	}

	/**
	 * Channels of every user whose feed wasn't read since the given time
	 *
	 * @return list<YouTubeChannel> The longest unchecked first
	 */
	public function findDue(int $checkedBefore, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->orX(
				$qb->expr()->isNull('last_checked'),
				$qb->expr()->lt('last_checked', $qb->createNamedParameter($checkedBefore, IQueryBuilder::PARAM_INT)),
			))
			->orderBy('last_checked', 'ASC')
			->setMaxResults($limit);
		return array_values($this->findEntities($qb));
	}
}
