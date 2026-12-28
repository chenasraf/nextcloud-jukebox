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
 * Where each user is in each audiobook, so listening picks up where it stopped.
 */
final class Version1Date20261228000004 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable('jukebox_book_progress')) {
			return null;
		}
		$table = $schema->createTable('jukebox_book_progress');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('user_id', Types::STRING, ['length' => 64, 'notnull' => true]);
		$table->addColumn('book_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('file_index', Types::INTEGER, ['notnull' => true, 'default' => 0]);
		$table->addColumn('position_ms', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$table->addColumn('book_position_ms', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$table->addColumn('updated', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['user_id', 'book_id'], 'book_progress_user_book_uq');
		return $schema;
	}
}
