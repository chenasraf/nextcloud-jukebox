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
 * YouTube channels each listener follows, and which channel a YouTube video
 * came in from.
 */
final class Version1Date20261229000001 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$changed = false;

		if (!$schema->hasTable('jukebox_youtube_channels')) {
			$table = $schema->createTable('jukebox_youtube_channels');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			// YouTube's UC… channel id
			$table->addColumn('channel_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('title', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('thumbnail_url', Types::STRING, ['notnull' => false, 'length' => 512]);
			$table->addColumn('added', Types::BIGINT, ['notnull' => true, 'unsigned' => true, 'default' => 0]);
			$table->addColumn('last_checked', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$table->addColumn('last_error', Types::STRING, ['notnull' => false, 'length' => 512]);
			// Nextcloud caps the default <table>_pkey name at 30 characters
			$table->setPrimaryKey(['id'], 'jukebox_ytc_pk');
			$table->addUniqueIndex(['user_id', 'channel_id'], 'jukebox_ytc_user_channel');
			$changed = true;
		}

		$videos = $schema->getTable('jukebox_youtube_videos');
		if (!$videos->hasColumn('channel_sub_id')) {
			// The followed channel it came in from; null for a video added by link
			$videos->addColumn('channel_sub_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$videos->addIndex(['channel_sub_id'], 'jukebox_yt_channel_sub');
			$changed = true;
		}
		if (!$videos->hasColumn('published')) {
			$videos->addColumn('published', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$changed = true;
		}

		return $changed ? $schema : null;
	}
}
