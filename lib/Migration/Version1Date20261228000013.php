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
 * An episode's chapters: the chapters file its feed links to, and the
 * chapters themselves once read (JSON), from that file or from the feed.
 */
final class Version1Date20261228000013 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$table = $schema->getTable('jukebox_podcast_eps');
		if ($table->hasColumn('chapters_url')) {
			return null;
		}
		$table->addColumn('chapters_url', Types::STRING, ['notnull' => false, 'length' => 2000]);
		$table->addColumn('chapters', Types::TEXT, ['notnull' => false]);
		return $schema;
	}
}
