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
 * The listener's own groups for a saved station ("Morning", "Jazz"…), as a
 * JSON list. Radio Browser's tags stay in `tags`.
 */
final class Version1Date20261228000015 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$table = $schema->getTable('jukebox_radio_stations');
		if ($table->hasColumn('user_groups')) {
			return null;
		}
		$table->addColumn('user_groups', Types::TEXT, ['notnull' => false]);
		return $schema;
	}
}
