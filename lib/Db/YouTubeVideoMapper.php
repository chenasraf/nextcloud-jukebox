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
 * @template-extends QBMapper<YouTubeVideo>
 */
class YouTubeVideoMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Application::tableName('youtube_videos'), YouTubeVideo::class);
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function find(string $userId, int $id): YouTubeVideo {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		return $this->findEntity($qb);
	}

	public function findByVideoId(string $userId, string $videoId): ?YouTubeVideo {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('video_id', $qb->createNamedParameter($videoId)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * @return list<YouTubeVideo> The most recently added first
	 */
	public function findAll(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('added', 'DESC')
			->addOrderBy('published', 'DESC')
			->addOrderBy('id', 'DESC');
		return array_values($this->findEntities($qb));
	}

	/**
	 * Of these YouTube video ids, the ones the user already has
	 *
	 * @param list<string> $videoIds
	 * @return array<string, true>
	 */
	public function existing(string $userId, array $videoIds): array {
		if ($videoIds === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('video_id')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->in('video_id', $qb->createNamedParameter($videoIds, IQueryBuilder::PARAM_STR_ARRAY)));
		$result = $qb->executeQuery();
		$found = [];
		while (($id = $result->fetchOne()) !== false) {
			$found[(string)$id] = true;
		}
		$result->closeCursor();
		return $found;
	}

	/**
	 * When a channel is unfollowed: its videos go, except those in a playlist,
	 * which stay as if added by link
	 */
	public function releaseChannel(int $channelSubId): void {
		$inPlaylists = $this->db->getQueryBuilder();
		$inPlaylists->select('media_id')->from(Application::tableName('playlist_items'))
			->where($inPlaylists->expr()->eq('media_type', $inPlaylists->createNamedParameter('youtube')));
		$result = $inPlaylists->executeQuery();
		$kept = [];
		while (($id = $result->fetchOne()) !== false) {
			$kept[] = (int)$id;
		}
		$result->closeCursor();

		foreach ($this->findForChannel($channelSubId) as $video) {
			if (in_array($video->getId(), $kept, true)) {
				$video->setChannelSubId(null);
				$this->update($video);
			} else {
				$this->delete($video);
			}
		}
	}

	/**
	 * @return list<YouTubeVideo>
	 */
	public function findForChannel(int $channelSubId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('channel_sub_id', $qb->createNamedParameter($channelSubId, IQueryBuilder::PARAM_INT)));
		return array_values($this->findEntities($qb));
	}
}
