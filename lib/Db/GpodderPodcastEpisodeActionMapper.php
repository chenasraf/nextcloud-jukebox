<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<GpodderPodcastEpisodeAction>
 */
class GpodderPodcastEpisodeActionMapper extends QBMapper {
	public function __construct(
		IDBConnection $db,
	) {
		parent::__construct($db, 'gpodder_episode_action', GpodderPodcastEpisodeAction::class);
	}

	/**
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException
	 * @throws DoesNotExistException
	 */
	public function find(string $userId, string $id): GpodderPodcastEpisodeAction {
		/* @var $qb IQueryBuilder */
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()
					->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_STR))
			)
			->andWhere(
				$qb->expr()
					->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR))
			);
		return $this->findEntity($qb);
	}

	/**
	 * @return array<GpodderPodcastEpisodeAction>
	 */
	public function findAll(): array {
		/* @var $qb IQueryBuilder */
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName());
		return $this->findEntities($qb);
	}

	/**
	 * Find all actions for a given user ID
	 * @param string $userId
	 * @return array<GpodderPodcastEpisodeAction>
	 */
	/**
	 * A user's episode actions from `$sinceEpoch` on, oldest first.
	 *
	 * @return list<GpodderPodcastEpisodeAction>
	 */
	public function findSince(string $userId, int $sinceEpoch): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->gte('timestamp_epoch', $qb->createNamedParameter($sinceEpoch, IQueryBuilder::PARAM_INT)))
			->orderBy('timestamp_epoch', 'ASC')
			->addOrderBy('id', 'ASC');
		return array_values($this->findEntities($qb));
	}

	/**
	 * Record an episode action the way gpoddersync's clients read it. Times
	 * are in seconds, -1 when unknown.
	 *
	 * gpoddersync keeps one row per episode and user (unique on the episode
	 * URL, and on the GUID), so a newer action replaces the row's values.
	 */
	public function upsertAction(
		string $userId,
		string $podcastUrl,
		string $episodeUrl,
		?string $guid,
		string $action,
		int $started,
		int $position,
		int $total,
		int $timestampEpoch,
	): void {
		$find = $this->db->getQueryBuilder();
		$match = $find->expr()->eq('episode', $find->createNamedParameter($episodeUrl));
		if ($guid !== null && $guid !== '') {
			$match = $find->expr()->orX($match, $find->expr()->eq('guid', $find->createNamedParameter($guid)));
		}
		$find->select('id', 'timestamp_epoch')->from($this->getTableName())
			->where($find->expr()->eq('user_id', $find->createNamedParameter($userId)))
			->andWhere($match)
			->setMaxResults(1);
		$result = $find->executeQuery();
		$existing = $result->fetch();
		$result->closeCursor();
		$id = is_array($existing) ? $existing['id'] : false;

		// A phone app's newer progress stays: an older event from here would take it back
		if (is_array($existing) && (int)$existing['timestamp_epoch'] > $timestampEpoch) {
			return;
		}

		$qb = $this->db->getQueryBuilder();
		$values = [
			'podcast' => $qb->createNamedParameter($podcastUrl),
			'episode' => $qb->createNamedParameter($episodeUrl),
			'guid' => $qb->createNamedParameter($guid),
			'action' => $qb->createNamedParameter($action),
			'started' => $qb->createNamedParameter($started, IQueryBuilder::PARAM_INT),
			'position' => $qb->createNamedParameter($position, IQueryBuilder::PARAM_INT),
			'total' => $qb->createNamedParameter($total, IQueryBuilder::PARAM_INT),
			'timestamp' => $qb->createNamedParameter(gmdate('Y-m-d H:i:s', $timestampEpoch)),
			'timestamp_epoch' => $qb->createNamedParameter($timestampEpoch, IQueryBuilder::PARAM_INT),
		];

		if ($id !== false) {
			$qb->update($this->getTableName());
			foreach ($values as $column => $value) {
				$qb->set($column, $value);
			}
			$qb->where($qb->expr()->eq('id', $qb->createNamedParameter((int)$id, IQueryBuilder::PARAM_INT)))
				->executeStatement();
			return;
		}

		$values['user_id'] = $qb->createNamedParameter($userId);
		$qb->insert($this->getTableName())->values($values)->executeStatement();
	}

	public function findAllByUserId(string $userId): array {
		/* @var $qb IQueryBuilder */
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()
					->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR))
			);
		return $this->findEntities($qb);
	}
}
