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
 * When each audiobook was added to the library, for sorting by "recently added".
 * Books already scanned take their files' modification time, the closest
 * record there is of when they arrived.
 */
final class Version1Date20261230000001 extends SimpleMigrationStep {
	public function __construct(
		private IDBConnection $db,
	) {
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$table = $schema->getTable('jukebox_books');
		if ($table->hasColumn('added')) {
			return null;
		}
		$table->addColumn('added', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		return $schema;
	}

	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update('jukebox_books')
			->set('added', 'mtime')
			->where($qb->expr()->eq('added', $qb->createNamedParameter(0)))
			->andWhere($qb->expr()->gt('mtime', $qb->createNamedParameter(0)))
			->executeStatement();
	}
}
