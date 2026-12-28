<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Cron;

use OCA\Jukebox\Service\YouTubeChannels;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/**
 * Takes in new videos from followed YouTube channels. Each channel is due
 * hourly; the job wakes more often so a channel doesn't wait a second hour
 * when one run lands just short of it.
 */
class RefreshYouTubeChannelsJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private YouTubeChannels $channels,
	) {
		parent::__construct($time);
		$this->setInterval(15 * 60);
		$this->setTimeSensitivity(self::TIME_INSENSITIVE);
	}

	#[\Override]
	protected function run(mixed $argument): void {
		$this->channels->refreshDue();
	}
}
