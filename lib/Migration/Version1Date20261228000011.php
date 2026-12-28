<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Migration;

use Closure;
use OCA\Jukebox\Service\TrackTags;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Lyrics embedded in a song's tags. Tracks scanned before this column existed
 * get them from the tags saved with them.
 */
final class Version1Date20261228000011 extends SimpleMigrationStep {
	public function __construct(
		private IDBConnection $db,
	) {
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$table = $schema->getTable('jukebox_music');
		if ($table->hasColumn('lyrics')) {
			return null;
		}
		$table->addColumn('lyrics', Types::TEXT, ['notnull' => false]);
		return $schema;
	}

	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$select = $this->db->getQueryBuilder();
		$select->select('id', 'raw_data')
			->from('jukebox_music')
			->where($select->expr()->isNull('lyrics'))
			->andWhere($select->expr()->iLike('raw_data', $select->createNamedParameter('%lyric%')));

		$update = $this->db->getQueryBuilder();
		$update->update('jukebox_music')
			->set('lyrics', $update->createParameter('lyrics'))
			->where($update->expr()->eq('id', $update->createParameter('id')));

		$result = $select->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$info = json_decode((string)$row['raw_data'], true);
			if (!is_array($info)) {
				continue;
			}
			$lyrics = (new TrackTags($info))->lyrics();
			if ($lyrics === null) {
				continue;
			}
			$update->setParameter('lyrics', $lyrics)
				->setParameter('id', (int)$row['id'], IQueryBuilder::PARAM_INT)
				->executeStatement();
		}
		$result->closeCursor();
	}
}
