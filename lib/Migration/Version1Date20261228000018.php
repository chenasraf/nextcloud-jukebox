<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Playlists and their items. An item names its media by type and id, so one
 * playlist can mix songs, podcast episodes, videos and stations.
 */
final class Version1Date20261228000018 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$changed = false;
		if (!$schema->hasTable('jukebox_playlists')) {
			$table = $schema->createTable('jukebox_playlists');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('user_id', Types::STRING, ['length' => 64, 'notnull' => true]);
			$table->addColumn('name', Types::STRING, ['length' => 255, 'notnull' => true]);
			$table->addColumn('description', Types::TEXT, ['notnull' => false]);
			$table->addColumn('created', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('updated', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('last_index', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['user_id'], 'jukebox_playlists_user_idx');
			$changed = true;
		}
		if (!$schema->hasTable('jukebox_playlist_items')) {
			$table = $schema->createTable('jukebox_playlist_items');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('playlist_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('position', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('media_type', Types::STRING, ['length' => 16, 'notnull' => true]);
			$table->addColumn('media_id', Types::STRING, ['length' => 64, 'notnull' => true]);
			$table->addColumn('added', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['playlist_id', 'position'], 'jukebox_playlist_items_idx');
			$changed = true;
		}
		return $changed ? $schema : null;
	}
}
