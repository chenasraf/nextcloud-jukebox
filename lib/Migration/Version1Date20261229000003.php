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
 * Favorite podcasts, and the listener's own groups for each ("Morning",
 * "Tech"…) as a JSON list, the same as radio stations have.
 */
final class Version1Date20261229000003 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$table = $schema->getTable('jukebox_podcast_subs');
		$changed = false;
		if (!$table->hasColumn('favorited')) {
			// Nullable: Oracle can't hold a NOT NULL boolean
			$table->addColumn('favorited', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$changed = true;
		}
		if (!$table->hasColumn('user_groups')) {
			$table->addColumn('user_groups', Types::TEXT, ['notnull' => false]);
			$changed = true;
		}
		return $changed ? $schema : null;
	}
}
