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
 * When each subscription's state last reached gPodder Sync. Empty means a
 * change made in Jukebox still has to be sent.
 */
final class Version1Date20261228000005 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if (!$schema->hasTable('jukebox_podcast_subs')) {
			return null;
		}
		$table = $schema->getTable('jukebox_podcast_subs');
		if ($table->hasColumn('gpodder_synced_at')) {
			return null;
		}
		$table->addColumn('gpodder_synced_at', Types::BIGINT, ['notnull' => false]);
		return $schema;
	}
}
