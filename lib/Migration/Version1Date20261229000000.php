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
 * YouTube videos each listener added, played in YouTube's embedded player.
 */
final class Version1Date20261229000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable('jukebox_youtube_videos')) {
			return null;
		}
		$table = $schema->createTable('jukebox_youtube_videos');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		// YouTube's 11-character video id
		$table->addColumn('video_id', Types::STRING, ['notnull' => true, 'length' => 32]);
		$table->addColumn('title', Types::STRING, ['notnull' => false, 'length' => 512]);
		$table->addColumn('channel_name', Types::STRING, ['notnull' => false, 'length' => 255]);
		$table->addColumn('channel_url', Types::STRING, ['notnull' => false, 'length' => 512]);
		$table->addColumn('thumbnail_url', Types::STRING, ['notnull' => false, 'length' => 512]);
		$table->addColumn('duration', Types::INTEGER, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('added', Types::BIGINT, ['notnull' => true, 'unsigned' => true, 'default' => 0]);
		$table->addColumn('position', Types::INTEGER, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('watched_at', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['user_id', 'video_id'], 'jukebox_yt_user_video');
		return $schema;
	}
}
