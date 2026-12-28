<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use OCA\Jukebox\AppInfo\Application;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\Exception as DBException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<JukeboxEntity>
 */
class JukeboxEntityMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, Application::tableName('entities'), JukeboxEntity::class);
	}

	/**
	 * The entity of a type with this name, matched by normalized name; created
	 * when missing, keeping the first spelling seen.
	 */
	public function findOrCreate(string $type, string $name): JukeboxEntity {
		$normalized = JukeboxEntity::normalize($name);
		$existing = $this->findByTypeAndNormalizedName($type, $normalized);
		if ($existing !== null) {
			return $existing;
		}

		$entity = new JukeboxEntity();
		$entity->setType($type);
		$entity->setName(trim($name));
		$entity->setNormalizedName($normalized);
		try {
			return $this->insert($entity);
		} catch (DBException $e) {
			// Another scan inserted it between the lookup and the insert
			if ($e->getReason() === DBException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				$existing = $this->findByTypeAndNormalizedName($type, $normalized);
				if ($existing !== null) {
					return $existing;
				}
			}
			throw $e;
		}
	}

	/**
	 * @param list<int> $ids
	 * @return array<int, JukeboxEntity> Entities by id
	 */
	public function findByIds(array $ids): array {
		$found = [];
		foreach (array_chunk(array_values(array_unique($ids)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from($this->getTableName())
				->where($qb->expr()->in('id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			foreach ($this->findEntities($qb) as $entity) {
				$found[$entity->getId()] = $entity;
			}
		}
		return $found;
	}

	private function findByTypeAndNormalizedName(string $type, string $normalized): ?JukeboxEntity {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('type', $qb->createNamedParameter($type)))
			->andWhere($qb->expr()->eq('normalized_name', $qb->createNamedParameter($normalized)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}
}
