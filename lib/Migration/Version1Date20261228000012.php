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
 * Per-podcast settings, and which episodes have a downloaded copy.
 *
 * - auto_download_since: new episodes published from then on are downloaded
 *   by themselves; null when automatic downloads are off
 * - keep_latest: played downloads past the newest this many are removed; 0 keeps all
 * - skip_intro: seconds an episode starts at when it hasn't been started
 * - download_file_id: the episode's downloaded file in the user's storage
 * - download_skipped: the listener removed this download, or it can't be
 *   downloaded, so automatic downloads leave it alone
 */
final class Version1Date20261228000012 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$changed = false;

		$subs = $schema->getTable('jukebox_podcast_subs');
		if (!$subs->hasColumn('auto_download_since')) {
			$subs->addColumn('auto_download_since', Types::BIGINT, ['notnull' => false]);
			$subs->addColumn('keep_latest', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$subs->addColumn('skip_intro', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$changed = true;
		}

		$episodes = $schema->getTable('jukebox_podcast_eps');
		if (!$episodes->hasColumn('download_file_id')) {
			$episodes->addColumn('download_file_id', Types::BIGINT, ['notnull' => false]);
			$episodes->addColumn('download_skipped', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$changed = true;
		}

		return $changed ? $schema : null;
	}
}
