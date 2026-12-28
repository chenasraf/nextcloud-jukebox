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
 * A track's ReplayGain adjustments in dB, so the player can even out loudness.
 * Tracks scanned before these columns existed get them from the tags saved
 * with them.
 */
final class Version1Date20261228000010 extends SimpleMigrationStep {
	public function __construct(
		private IDBConnection $db,
	) {
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$table = $schema->getTable('jukebox_music');
		if ($table->hasColumn('replaygain_track')) {
			return null;
		}
		$table->addColumn('replaygain_track', Types::FLOAT, ['notnull' => false]);
		$table->addColumn('replaygain_album', Types::FLOAT, ['notnull' => false]);
		return $schema;
	}

	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$select = $this->db->getQueryBuilder();
		$select->select('id', 'raw_data')
			->from('jukebox_music')
			->where($select->expr()->isNull('replaygain_track'))
			->andWhere($select->expr()->isNull('replaygain_album'))
			->andWhere($select->expr()->iLike('raw_data', $select->createNamedParameter('%replay%')));

		$update = $this->db->getQueryBuilder();
		$update->update('jukebox_music')
			->set('replaygain_track', $update->createParameter('track'))
			->set('replaygain_album', $update->createParameter('album'))
			->where($update->expr()->eq('id', $update->createParameter('id')));

		$result = $select->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$info = json_decode((string)$row['raw_data'], true);
			if (!is_array($info)) {
				continue;
			}
			$tags = new TrackTags($info);
			$track = $tags->replayGain('track');
			$album = $tags->replayGain('album');
			if ($track === null && $album === null) {
				continue;
			}
			$update->setParameter('track', $track, $track === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_STR)
				->setParameter('album', $album, $album === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_STR)
				->setParameter('id', (int)$row['id'], IQueryBuilder::PARAM_INT)
				->executeStatement();
		}
		$result->closeCursor();
	}
}
