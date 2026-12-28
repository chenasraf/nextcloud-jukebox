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
 * Whether a podcast notifies its listener of new episodes; on unless they turn it off.
 */
final class Version1Date20261228000014 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$table = $schema->getTable('jukebox_podcast_subs');
		if ($table->hasColumn('notify_new_episodes')) {
			return null;
		}
		$table->addColumn('notify_new_episodes', Types::BOOLEAN, ['notnull' => false, 'default' => true]);
		return $schema;
	}
}
