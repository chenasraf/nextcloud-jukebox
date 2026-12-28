<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Cron;

use OCA\Jukebox\Service\PodcastDownloadManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

class PodcastDownloadJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private PodcastDownloadManager $manager,
	) {
		parent::__construct($time);

		// As often as feeds are checked, so a new episode downloads soon after it's found
		$this->setInterval(900);
		// Downloads can take minutes; run when the server isn't busy with quicker jobs
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	#[\Override]
	protected function run(mixed $argument): void {
		$this->manager->run();
	}
}
