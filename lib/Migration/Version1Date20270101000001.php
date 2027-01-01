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
 * A station's details as they were when it went into a playlist, so the
 * playlist can still name a station nobody saved once radio-browser stops
 * listing it.
 */
final class Version1Date20270101000001 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$table = $schema->getTable('jukebox_playlist_items');
		if ($table->hasColumn('media_data')) {
			return null;
		}
		$table->addColumn('media_data', Types::TEXT, ['notnull' => false]);
		return $schema;
	}
}
