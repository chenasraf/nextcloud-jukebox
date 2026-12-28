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
 * Where the listener stopped watching a video (seconds) and when, so it can
 * resume and show under "Continue watching". Null once it's watched to the end.
 */
final class Version1Date20261228000017 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$table = $schema->getTable('jukebox_videos');
		if ($table->hasColumn('position')) {
			return null;
		}
		$table->addColumn('position', Types::INTEGER, ['notnull' => false]);
		$table->addColumn('watched_at', Types::BIGINT, ['notnull' => false]);
		return $schema;
	}
}
