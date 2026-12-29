<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Migration;

use Closure;
use OCA\Jukebox\Cron\FetchStationArtworkJob;
use OCP\BackgroundJob\IJobList;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Looks for pictures for the radio stations saved so far: saving one never
 * kept Radio Browser's logo, and stations without one can take their
 * website's. It runs once, in the background.
 */
final class Version1Date20261229000006 extends SimpleMigrationStep {
	public function __construct(
		private IJobList $jobList,
	) {
	}

	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$this->jobList->add(FetchStationArtworkJob::class);
	}
}
