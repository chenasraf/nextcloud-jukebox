<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Migration;

use Closure;
use OCA\Jukebox\Service\EpisodeName;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * The show, season and episode a video is, read from its name and folders.
 * Videos already scanned get them from their stored path.
 */
final class Version1Date20261228000016 extends SimpleMigrationStep {
	public function __construct(
		private IDBConnection $db,
	) {
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$table = $schema->getTable('jukebox_videos');
		if ($table->hasColumn('series')) {
			return null;
		}
		$table->addColumn('series', Types::STRING, ['notnull' => false, 'length' => 255]);
		$table->addColumn('season_number', Types::INTEGER, ['notnull' => false]);
		$table->addColumn('episode_number', Types::INTEGER, ['notnull' => false]);
		$table->addColumn('episode_title', Types::STRING, ['notnull' => false, 'length' => 255]);
		$table->addIndex(['user_id', 'series'], 'jukebox_videos_series_idx');
		return $schema;
	}

	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$select = $this->db->getQueryBuilder();
		$select->select('id', 'path')->from('jukebox_videos')->where($select->expr()->isNull('series'));

		$update = $this->db->getQueryBuilder();
		$update->update('jukebox_videos')
			->set('series', $update->createParameter('series'))
			->set('season_number', $update->createParameter('season'))
			->set('episode_number', $update->createParameter('episode'))
			->set('episode_title', $update->createParameter('title'))
			->where($update->expr()->eq('id', $update->createParameter('id')));

		$result = $select->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$parsed = EpisodeName::parse((string)$row['path']);
			if ($parsed === null) {
				continue;
			}
			$update->setParameter('series', mb_substr($parsed['series'], 0, 255))
				->setParameter('season', $parsed['season'], IQueryBuilder::PARAM_INT)
				->setParameter('episode', $parsed['episode'], IQueryBuilder::PARAM_INT)
				->setParameter('title', $parsed['title'] === null ? null : mb_substr($parsed['title'], 0, 255), $parsed['title'] === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_STR)
				->setParameter('id', (int)$row['id'], IQueryBuilder::PARAM_INT)
				->executeStatement();
		}
		$result->closeCursor();
	}
}
