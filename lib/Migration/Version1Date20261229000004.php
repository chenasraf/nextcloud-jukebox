<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Migration;

use Closure;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Reads every audiobook folder again on the next scan: the scanner skips a
 * folder whose files are no newer than its saved books, and books grouped by
 * shared "Opening Credits" titles or missing their text-track chapters need
 * re-reading to come out right.
 */
final class Version1Date20261229000004 extends SimpleMigrationStep {
	public function __construct(
		private IDBConnection $db,
	) {
	}

	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update('jukebox_books')->set('mtime', $qb->createNamedParameter(0))->executeStatement();
	}
}
