<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use OCA\Jukebox\AppInfo\Application;
use OCP\AppFramework\Db\QBMapper;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * @template-extends QBMapper<PodcastEpisodePlay>
 */
class PodcastEpisodePlayMapper extends QBMapper {
	public function __construct(
		IDBConnection $db,
		private LoggerInterface $logger,
	) {
		parent::__construct($db, Application::tableName('podcast_ep_plays'), PodcastEpisodePlay::class);
	}

	/**
	 * Find play for a given user and episode ID
	 *
	 * @param string $userId
	 * @param int $episodeId
	 * @return PodcastEpisodePlay
	 */
	public function findOneByEpisodeId(string $userId, int $episodeId): PodcastEpisodePlay {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('episode_id', $qb->createNamedParameter($episodeId)))
			->orderBy('timestamp', 'DESC')
			->addOrderBy('id', 'DESC')
			->setMaxResults(1);
		return $this->findEntity($qb);
	}

	/**
	 * Get the position of a podcast episode play for a user and episode ID
	 *
	 * @param string $userId
	 * @param int $episodeId
	 * @return ?int
	 */
	public function getPositionForEpisode(string $userId, int $episodeId): ?int {
		try {
			$row = $this->findOneByEpisodeId($userId, $episodeId);

			return $row->getPosition();
		} catch (\Exception $e) {
			$this->logger->error('Failed to get position for episode play: ' . $e->getMessage());
			return null;
		}
	}

	/**
	 * Find plays for a given user and episode GUID
	 *
	 * @param string $userId
	 * @param string $guid
	 * @return PodcastEpisodePlay[]
	 */
	public function findByUserAndGuid(string $userId, string $guid): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('episode_guid', $qb->createNamedParameter($guid)));

		return $this->findEntities($qb);
	}

	/**
	 * Get latest playback for a user and episode (e.g. for resume)
	 *
	 * @param string $userId
	 * @param string $guid
	 * @return PodcastEpisodePlay|null
	 */
	public function findLatestPlay(string $userId, string $guid): ?PodcastEpisodePlay {
		return $this->findLatestPlays($userId, [$guid])[$guid] ?? null;
	}

	/**
	 * The latest play of each episode, for many episodes in a few queries.
	 *
	 * @param list<string> $guids
	 * @return array<string, PodcastEpisodePlay> By episode GUID; episodes never played are absent
	 */
	public function findLatestPlays(string $userId, array $guids): array {
		$latest = [];
		foreach (array_chunk(array_values(array_unique($guids)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from($this->getTableName())
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->in('episode_guid', $qb->createNamedParameter($chunk, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR_ARRAY)))
				->orderBy('timestamp', 'ASC')
				->addOrderBy('id', 'ASC');
			foreach ($this->findEntities($qb) as $play) {
				$latest[$play->getEpisodeGuid()] = $play;
			}
		}
		return $latest;
	}

	/**
	 * The user's listening events not yet sent to gPodder Sync, newest first.
	 * Events that came from gpodder are never sent back.
	 *
	 * @return list<PodcastEpisodePlay>
	 */
	public function findGpodderUnsent(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->isNull('gpodder_synced_at'))
			->andWhere($qb->expr()->orX(
				$qb->expr()->isNull('device'),
				$qb->expr()->neq('device', $qb->createNamedParameter('gpodder')),
			))
			->orderBy('timestamp', 'DESC')
			->addOrderBy('id', 'DESC');
		return array_values($this->findEntities($qb));
	}

	/**
	 * Whether gPodder Sync already has a later event for this episode than the
	 * one given: one sent from here, or one that came from a phone
	 */
	public function hasNewerSynced(string $userId, string $guid, int $timestamp, ?int $id): bool {
		$id ??= 0;
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('episode_guid', $qb->createNamedParameter($guid)))
			->andWhere($qb->expr()->isNotNull('gpodder_synced_at'))
			->andWhere($qb->expr()->orX(
				$qb->expr()->gt('timestamp', $qb->createNamedParameter($timestamp, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)),
				$qb->expr()->andX(
					$qb->expr()->eq('timestamp', $qb->createNamedParameter($timestamp, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)),
					$qb->expr()->gt('id', $qb->createNamedParameter($id, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)),
				),
			))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$found = $result->fetchOne() !== false;
		$result->closeCursor();
		return $found;
	}

	/**
	 * Whether an event for this episode reached gPodder Sync at or after `$since`
	 */
	public function wasSentToGpodderSince(string $userId, string $guid, int $since): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('episode_guid', $qb->createNamedParameter($guid)))
			->andWhere($qb->expr()->gte('gpodder_synced_at', $qb->createNamedParameter($since, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$found = $result->fetchOne() !== false;
		$result->closeCursor();
		return $found;
	}

	/**
	 * Find an existing match in the gpodder database for a user, episode GUID, and timestamp
	 * @param string $userId
	 * @param string $guid
	 * @param int $timestamp
	 * @return PodcastEpisodePlay
	 */
	public function findGpodderExistingMatch(string $userId, string $guid, int $timestamp): ?PodcastEpisodePlay {
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select('id')
				->from($this->getTableName())
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->eq('episode_guid', $qb->createNamedParameter($guid)))
				->andWhere($qb->expr()->eq('timestamp', $qb->createNamedParameter($timestamp)))
				->setMaxResults(1);

			return $this->findEntity($qb);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			// No match found
			return null;
		} catch (\Exception $e) {
			$this->logger->error('Failed to find gpodder existing match: ' . $e->getMessage());
			return null;
		}
	}
}
