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
 * The chapters of a book a user has listened to, by their place in the book,
 * which stays the same when a rescan writes the chapters again.
 */
final class Version1Date20261229000005 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable('jukebox_book_listened')) {
			return null;
		}
		$table = $schema->createTable('jukebox_book_listened');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('book_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('position', Types::INTEGER, ['notnull' => true, 'unsigned' => true, 'default' => 0]);
		$table->addColumn('listened_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true, 'default' => 0]);
		$table->setPrimaryKey(['id'], 'jukebox_bkl_pk');
		$table->addUniqueIndex(['user_id', 'book_id', 'position'], 'jukebox_bkl_chapter');
		$table->addIndex(['book_id'], 'jukebox_bkl_book');
		return $schema;
	}
}
