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
 * @template-extends QBMapper<GpodderPodcastSubscription>
 */
class GpodderPodcastSubscriptionMapper extends QBMapper {
	public function __construct(
		IDBConnection $db,
	) {
		parent::__construct($db, 'gpodder_subscriptions', GpodderPodcastSubscription::class);
	}

	/**
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException
	 * @throws DoesNotExistException
	 */
	public function find(string $id): GpodderPodcastSubscription {
		/* @var $qb IQueryBuilder */
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()
					->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_STR))
			);
		return $this->findEntity($qb);
	}

	public function findByUrl(string $userId, string $url): ?GpodderPodcastSubscription {
		/* @var $qb IQueryBuilder */
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()
					->eq('url', $qb->createNamedParameter($url, IQueryBuilder::PARAM_STR))
			)
			->andWhere(
				$qb->expr()
					->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR))
			);
		return $this->findEntity($qb);
	}

	public function remove(string $id): void {
		/* @var $qb IQueryBuilder */
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where(
				$qb->expr()
					->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_STR))
			);
		$qb->executeStatement();
	}

	/**
	 * @param string $userId
	 * @param bool $subscribed
	 * @return array<GpodderPodcastSubscription>
	 */
	public function findAllBySubscribed(string $userId, bool $subscribed): array {
		/* @var $qb IQueryBuilder */
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()
					->eq('subscribed', $qb->createNamedParameter($subscribed, IQueryBuilder::PARAM_BOOL))
			)
			->andWhere(
				$qb->expr()
					->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR))
			);
		return $this->findEntities($qb);
	}

	/**
	 * @param string $projectId
	 * @return array<GpodderPodcastSubscription>
	 */
	public function findAll(): array {
		/* @var $qb IQueryBuilder */
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName());
		return $this->findEntities($qb);
	}

	/**
	 * Find subscriptions by user ID
	 * @param string $userId
	 * @return array<GpodderPodcastSubscription>
	 */
	/**
	 * A user's subscription rows changed at or after `$since`, oldest change first.
	 *
	 * @param string|null $since `updated` as gpoddersync stores it ("Y-m-d H:i:s"); null for all rows
	 * @return list<GpodderPodcastSubscription>
	 */
	public function findChangedSince(string $userId, ?string $since): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('updated', 'ASC')
			->addOrderBy('id', 'ASC');
		if ($since !== null) {
			$qb->andWhere($qb->expr()->gte('updated', $qb->createNamedParameter($since)));
		}
		return array_values($this->findEntities($qb));
	}

	/**
	 * Create or update the user's row for a feed. Written with the query builder
	 * so `subscribed = false` is stored even on a new row, which an entity
	 * insert would skip as an unchanged default.
	 *
	 * @param string $updated "Y-m-d H:i:s" in UTC; clients read changes since a time from it
	 * @return int The row's id
	 */
	public function upsert(string $userId, string $url, bool $subscribed, string $updated): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('url', $qb->createNamedParameter($url)))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$id = $result->fetchOne();
		$result->closeCursor();

		if ($id !== false) {
			$update = $this->db->getQueryBuilder();
			$update->update($this->getTableName())
				->set('subscribed', $update->createNamedParameter($subscribed, IQueryBuilder::PARAM_BOOL))
				->set('updated', $update->createNamedParameter($updated))
				->where($update->expr()->eq('id', $update->createNamedParameter((int)$id, IQueryBuilder::PARAM_INT)))
				->executeStatement();
			return (int)$id;
		}

		$insert = $this->db->getQueryBuilder();
		$insert->insert($this->getTableName())
			->values([
				'user_id' => $insert->createNamedParameter($userId),
				'url' => $insert->createNamedParameter($url),
				'subscribed' => $insert->createNamedParameter($subscribed, IQueryBuilder::PARAM_BOOL),
				'updated' => $insert->createNamedParameter($updated),
			])
			->executeStatement();
		return $insert->getLastInsertId();
	}

	/**
	 * Whether the user has any row for this feed in gpoddersync
	 */
	public function hasUrl(string $userId, string $url): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('url', $qb->createNamedParameter($url)))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$found = $result->fetchOne() !== false;
		$result->closeCursor();
		return $found;
	}

	public function findAllByUserId(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));

		return $this->findEntities($qb);
	}
}
