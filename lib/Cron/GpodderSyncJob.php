<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Cron;

use OCA\Jukebox\Service\GpodderSyncService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

class GpodderSyncJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private GpodderSyncService $service,
	) {
		parent::__construct($time);

		// Every 15 minutes: each run reads only rows past the user's markers
		$this->setInterval(900);
	}

	#[\Override]
	protected function run(mixed $argument): void {
		$this->service->syncAllUsers();
	}
}
