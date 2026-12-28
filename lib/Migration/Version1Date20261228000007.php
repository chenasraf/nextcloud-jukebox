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
 * How fresh each subscription's episodes are, and what the feed server said
 * last time, so an unchanged feed costs one conditional request.
 */
final class Version1Date20261228000007 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if (!$schema->hasTable('jukebox_podcast_subs')) {
			return null;
		}
		$table = $schema->getTable('jukebox_podcast_subs');
		$changed = false;
		$columns = [
			'last_fetched_at' => [Types::BIGINT, []],
			'etag' => [Types::STRING, ['length' => 255]],
			'last_modified' => [Types::STRING, ['length' => 64]],
			'last_fetch_error' => [Types::STRING, ['length' => 512]],
		];
		foreach ($columns as $name => [$type, $extra]) {
			if (!$table->hasColumn($name)) {
				$table->addColumn($name, $type, ['notnull' => false] + $extra);
				$changed = true;
			}
		}
		return $changed ? $schema : null;
	}
}
