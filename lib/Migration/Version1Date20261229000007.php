<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Notifications about new episodes and videos are opt-in, per podcast and
 * per YouTube channel. Podcasts had them on by default, so whether one was
 * chosen can't be told apart: they all start off.
 */
final class Version1Date20261229000007 extends SimpleMigrationStep {
	public function __construct(
		private IDBConnection $db,
	) {
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$podcasts = $schema->getTable('jukebox_podcast_subs');
		$podcasts->getColumn('notify_new_episodes')->setDefault(false);

		$channels = $schema->getTable('jukebox_youtube_channels');
		if (!$channels->hasColumn('notify_new_videos')) {
			// Nullable: Oracle can't hold a NOT NULL boolean
			$channels->addColumn('notify_new_videos', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
		}
		return $schema;
	}

	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update('jukebox_podcast_subs')
			->set('notify_new_episodes', $qb->createNamedParameter(false, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_BOOL))
			->executeStatement();
	}
}
