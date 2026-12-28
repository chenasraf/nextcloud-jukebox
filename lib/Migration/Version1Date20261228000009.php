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
 * A track's disc in a multi-disc set. Tracks scanned before this column
 * existed get their disc and track numbers from the tags saved with them,
 * so albums sort right without a rescan.
 */
final class Version1Date20261228000009 extends SimpleMigrationStep {
	public function __construct(
		private IDBConnection $db,
	) {
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$table = $schema->getTable('jukebox_music');
		if ($table->hasColumn('disc_number')) {
			return null;
		}
		$table->addColumn('disc_number', Types::INTEGER, ['notnull' => false]);
		return $schema;
	}

	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$select = $this->db->getQueryBuilder();
		$select->select('id', 'track_number', 'raw_data')
			->from('jukebox_music')
			->where($select->expr()->isNull('disc_number'))
			->andWhere($select->expr()->isNotNull('raw_data'));

		$update = $this->db->getQueryBuilder();
		$update->update('jukebox_music')
			->set('disc_number', $update->createParameter('disc'))
			->set('track_number', $update->createParameter('track'))
			->where($update->expr()->eq('id', $update->createParameter('id')));

		$result = $select->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$info = json_decode((string)$row['raw_data'], true);
			if (!is_array($info)) {
				continue;
			}
			$tags = new TrackTags($info);
			$disc = $tags->discNumber();
			$track = $tags->trackNumber() ?? ($row['track_number'] !== null ? (int)$row['track_number'] : null);
			if ($disc === null && $track === ($row['track_number'] !== null ? (int)$row['track_number'] : null)) {
				continue;
			}
			$update->setParameter('disc', $disc, $disc === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_INT)
				->setParameter('track', $track, $track === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_INT)
				->setParameter('id', (int)$row['id'], IQueryBuilder::PARAM_INT)
				->executeStatement();
		}
		$result->closeCursor();
	}
}
