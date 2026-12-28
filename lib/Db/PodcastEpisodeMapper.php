<?php

declare(strict_types=1);

namespace OCA\Jukebox\Db;

use OCA\Jukebox\AppInfo\Application;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<PodcastEpisode>
 */
class PodcastEpisodeMapper extends QBMapper {
	public function __construct(
		IDBConnection $db,
	) {
		parent::__construct($db, Application::tableName('podcast_eps'), PodcastEpisode::class);
	}

	/**
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException
	 * @throws DoesNotExistException
	 * @return PodcastEpisode
	 */
	public function findByGpodderId(string $userId, int $gpodderActionId): PodcastEpisode {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('action_id', $qb->createNamedParameter($gpodderActionId)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		return $this->findEntity($qb);
	}

	/**
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException
	 * @throws DoesNotExistException
	 * @return PodcastEpisode
	 */
	public function findByGuid(string $userId, string $guid): ?PodcastEpisode {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('guid', $qb->createNamedParameter($guid)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		return $this->findEntity($qb);
	}

	/**
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException
	 * @throws DoesNotExistException
	 * @return PodcastEpisode
	 */
	public function find(string $userId, int $id): PodcastEpisode {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		return $this->findEntity($qb);
	}

	/**
	 * @param string $userId
	 * @return PodcastEpisode[]
	 */
	public function findAll(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		return $this->findEntities($qb);
	}

	/**
	 * @param string $userId
	 * @param int $subscriptionId
	 * @return PodcastEpisode[]
	 */
	public function findBySubscription(string $userId, int $subscriptionId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('subscription_id', $qb->createNamedParameter($subscriptionId)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		return $this->findEntities($qb);
	}

	/**
	 * The user's episode with this GUID, or, failing that, this media URL: some
	 * apps report an episode by its audio URL only.
	 */
	public function findByGuidOrMediaUrl(string $userId, ?string $guid, string $mediaUrl): ?PodcastEpisode {
		foreach ([['guid', $guid], ['media_url', $mediaUrl]] as [$column, $value]) {
			if ($value === null || $value === '') {
				continue;
			}
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')->from($this->getTableName())
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->eq($column, $qb->createNamedParameter($value)))
				->setMaxResults(1);
			$episodes = $this->findEntities($qb);
			if ($episodes !== []) {
				return $episodes[0];
			}
		}
		return null;
	}

	/**
	 * The podcast's episodes published at or before `$until`
	 *
	 * @return list<PodcastEpisode>
	 */
	public function findPublishedUntil(string $userId, int $subscriptionId, \DateTimeInterface $until): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('subscription_id', $qb->createNamedParameter($subscriptionId, IQueryBuilder::PARAM_INT)))
			// As text: the date parameter type differs between the supported Nextcloud versions
			->andWhere($qb->expr()->lte('pub_date', $qb->createNamedParameter($until->format('Y-m-d H:i:s'))));
		return array_values($this->findEntities($qb));
	}

	/**
	 * The podcast's episode with this GUID. Scoped to the podcast: GUIDs are
	 * only unique within a feed, and two feeds may reuse one.
	 */
	public function findInSubscriptionByGuid(string $userId, int $subscriptionId, string $guid): ?PodcastEpisode {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('subscription_id', $qb->createNamedParameter($subscriptionId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('guid', $qb->createNamedParameter($guid)))
			->setMaxResults(1);
		$episodes = $this->findEntities($qb);
		return $episodes[0] ?? null;
	}

	public function hasEpisodes(string $userId, int $subscriptionId): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from($this->getTableName())
			->where($qb->expr()->eq('subscription_id', $qb->createNamedParameter($subscriptionId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$found = $result->fetchOne() !== false;
		$result->closeCursor();
		return $found;
	}
}
