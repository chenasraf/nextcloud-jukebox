<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Cron;

use OCA\Jukebox\Service\AudiobookScannerService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

class AudiobookScannerJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private AudiobookScannerService $service,
	) {
		parent::__construct($time);

		// Hourly: folders whose files are unchanged are skipped without reading them
		$this->setInterval(3600);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	#[\Override]
	protected function run(mixed $argument): void {
		$this->service->scanAllUsers();
	}
}
