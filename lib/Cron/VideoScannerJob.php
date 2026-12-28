<?php

declare(strict_types=1);

namespace OCA\Jukebox\Cron;

use OCA\Jukebox\Service\VideoScannerService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

class VideoScannerJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private VideoScannerService $service,
	) {
		parent::__construct($time);

		// Hourly: unchanged files are skipped, so a run only reads what was added or edited
		$this->setInterval(3600);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	#[\Override]
	protected function run(mixed $argument): void {
		$this->service->scanAllUsers();
	}
}
