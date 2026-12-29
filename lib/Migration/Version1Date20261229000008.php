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
 * Whether a podcast's page leaves out the episodes already played.
 */
final class Version1Date20261229000008 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$table = $schema->getTable('jukebox_podcast_subs');
		if ($table->hasColumn('hide_played')) {
			return null;
		}
		// Nullable: Oracle can't hold a NOT NULL boolean
		$table->addColumn('hide_played', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
		return $schema;
	}
}
