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
 * Audiobooks: books, their chapters, and the shared entities (authors,
 * narrators, series) books point at.
 *
 * Books are matched across rescans by `source_hash` rather than a path index:
 * paths are long enough to exceed MySQL's 3072-byte key limit.
 */
final class Version1Date20261228000002 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if (!$schema->hasTable('jukebox_entities')) {
			$entities = $schema->createTable('jukebox_entities');
			$entities->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$entities->addColumn('name', Types::STRING, ['length' => 255, 'notnull' => true]);
			$entities->addColumn('normalized_name', Types::STRING, ['length' => 255, 'notnull' => true]);
			$entities->addColumn('type', Types::STRING, ['length' => 50, 'notnull' => true]);
			$entities->addColumn('image_blob', Types::BLOB, ['notnull' => false]);
			$entities->addColumn('external_id', Types::STRING, ['length' => 255, 'notnull' => false]);
			$entities->addColumn('description', Types::TEXT, ['notnull' => false]);
			$entities->setPrimaryKey(['id']);
			$entities->addUniqueIndex(['normalized_name', 'type'], 'entities_name_type_idx');
		}

		if (!$schema->hasTable('jukebox_books')) {
			$books = $schema->createTable('jukebox_books');
			$books->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$books->addColumn('user_id', Types::STRING, ['length' => 64, 'notnull' => true]);
			$books->addColumn('title', Types::STRING, ['length' => 512, 'notnull' => true]);
			$books->addColumn('source_hash', Types::STRING, ['length' => 32, 'notnull' => true]);
			$books->addColumn('folder_path', Types::STRING, ['length' => 1024, 'notnull' => true]);
			$books->addColumn('author_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$books->addColumn('narrator_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$books->addColumn('series_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$books->addColumn('series_index', Types::STRING, ['length' => 16, 'notnull' => false]);
			$books->addColumn('description', Types::TEXT, ['notnull' => false]);
			$books->addColumn('cover', Types::BLOB, ['notnull' => false]);
			$books->addColumn('duration', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$books->addColumn('mtime', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$books->setPrimaryKey(['id']);
			$books->addIndex(['user_id'], 'books_user_idx');
			$books->addUniqueIndex(['user_id', 'source_hash'], 'books_user_source_idx');
		}

		if (!$schema->hasTable('jukebox_book_chapters')) {
			$chapters = $schema->createTable('jukebox_book_chapters');
			$chapters->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$chapters->addColumn('book_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$chapters->addColumn('position', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$chapters->addColumn('title', Types::STRING, ['length' => 512, 'notnull' => false]);
			$chapters->addColumn('path', Types::STRING, ['length' => 1024, 'notnull' => true]);
			$chapters->addColumn('start_ms', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$chapters->addColumn('duration_ms', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$chapters->setPrimaryKey(['id']);
			$chapters->addIndex(['book_id', 'position'], 'chapters_book_pos_idx');
		}

		return $schema;
	}
}
