<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Cron;

use OCA\Jukebox\Db\PodcastSubscriptionMapper;
use OCA\Jukebox\Service\PodcastRefresher;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/**
 * Checks podcast feeds for new episodes. Each feed is due hourly
 * (PodcastRefresher::INTERVAL_SECONDS); the job wakes more often so a feed
 * doesn't wait a second hour when one run lands just short of its interval.
 *
 * Queued with a user and subscription (on subscribe), it checks that one.
 */
class FetchPodcastEpisodesTask extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private PodcastSubscriptionMapper $subMapper,
		private PodcastRefresher $refresher,
	) {
		parent::__construct($time);
		$this->setInterval(900);
	}

	#[\Override]
	protected function run(mixed $argument): void {
		if (is_array($argument) && isset($argument['userId'], $argument['subscriptionId'])) {
			$subs = [$this->subMapper->find((string)$argument['userId'], (int)$argument['subscriptionId'])];
		} else {
			$subs = array_values($this->subMapper->findAllSubscribed());
		}
		$this->refresher->refresh($subs);
	}
}
