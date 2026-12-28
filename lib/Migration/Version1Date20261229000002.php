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
 * Who each playlist is shared with: a user or a group of the same Nextcloud.
 */
final class Version1Date20261229000002 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable('jukebox_playlist_shares')) {
			return null;
		}
		$table = $schema->createTable('jukebox_playlist_shares');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('playlist_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		// 'user' or 'group'
		$table->addColumn('share_type', Types::STRING, ['notnull' => true, 'length' => 16]);
		$table->addColumn('share_with', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('created', Types::BIGINT, ['notnull' => true, 'unsigned' => true, 'default' => 0]);
		// Nextcloud caps the default <table>_pkey name at 30 characters
		$table->setPrimaryKey(['id'], 'jukebox_pls_pk');
		$table->addUniqueIndex(['playlist_id', 'share_type', 'share_with'], 'jukebox_pls_unique');
		$table->addIndex(['share_type', 'share_with'], 'jukebox_pls_with');
		return $schema;
	}
}
