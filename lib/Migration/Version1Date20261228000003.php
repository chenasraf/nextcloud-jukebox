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
 * Each podcast subscription keeps the order its episodes are listed and
 * played in: newest first, or oldest first.
 */
final class Version1Date20261228000003 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if (!$schema->hasTable('jukebox_podcast_subs')) {
			return null;
		}
		$table = $schema->getTable('jukebox_podcast_subs');
		if ($table->hasColumn('episode_order')) {
			return null;
		}
		$table->addColumn('episode_order', Types::STRING, ['length' => 16, 'notnull' => true, 'default' => 'newest']);
		return $schema;
	}
}
