<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Cron;

use OCA\Jukebox\Db\PodcastSubscriptionMapper;
use OCA\Jukebox\Service\PodcastRefresher;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;

/**
 * A one-off check of a user's podcasts, or one of them, asked for by the user:
 * "Refresh all", or a new subscription whose feed was too slow to fetch at once.
 */
class RefreshPodcastsJob extends QueuedJob {
	public function __construct(
		ITimeFactory $time,
		private PodcastSubscriptionMapper $subMapper,
		private PodcastRefresher $refresher,
	) {
		parent::__construct($time);
	}

	#[\Override]
	protected function run(mixed $argument): void {
		if (!is_array($argument) || !isset($argument['userId'])) {
			return;
		}
		$userId = (string)$argument['userId'];
		$subs = isset($argument['subscriptionId'])
			? [$this->subMapper->find($userId, (int)$argument['subscriptionId'])]
			: array_values($this->subMapper->findAllBySubscribed($userId, true));
		$this->refresher->refresh($subs, force: true);
	}
}
