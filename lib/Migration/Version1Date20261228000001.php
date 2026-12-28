<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Drops the indexes on the 1024-character `path` columns. In utf8mb4 they exceed
 * MySQL's 3072-byte key limit, so the first migration no longer creates them;
 * this removes them from installs on databases that accepted them, keeping one
 * schema everywhere. Lookups filter on the indexed `user_id` as well.
 */
class Version1Date20261228000001 extends SimpleMigrationStep {
	private const PATH_INDEXES = [
		'jukebox_music' => 'media_path_idx',
		'jukebox_videos' => 'videos_path_idx',
	];

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$changed = false;

		foreach (self::PATH_INDEXES as $tableName => $index) {
			if (!$schema->hasTable($tableName)) {
				continue;
			}
			$table = $schema->getTable($tableName);
			if ($table->hasIndex($index)) {
				$table->dropIndex($index);
				$changed = true;
			}
		}

		return $changed ? $schema : null;
	}
}
