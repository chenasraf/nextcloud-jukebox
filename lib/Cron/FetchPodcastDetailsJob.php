<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Cron;

use OCA\Jukebox\Db\PodcastSubscriptionMapper;
use OCA\Jukebox\Service\PodcastRefresher;
use OCA\Jukebox\Service\PodcastSubscriptionWriterService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;

/**
 * Reads the feeds of podcasts added in bulk, such as from an OPML file: their
 * title, author, description and cover, then their episodes.
 */
class FetchPodcastDetailsJob extends QueuedJob {
	public function __construct(
		ITimeFactory $time,
		private PodcastSubscriptionMapper $subMapper,
		private PodcastSubscriptionWriterService $subWriter,
		private PodcastRefresher $refresher,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
	}

	#[\Override]
	protected function run(mixed $argument): void {
		if (!is_array($argument) || !isset($argument['userId'], $argument['subscriptionIds']) || !is_array($argument['subscriptionIds'])) {
			return;
		}
		$userId = (string)$argument['userId'];
		/** @var list<int|string> $ids */
		$ids = $argument['subscriptionIds'];
		foreach ($ids as $id) {
			try {
				$subscription = $this->subMapper->find($userId, (int)$id);
			} catch (DoesNotExistException) {
				continue;
			}
			try {
				$this->subWriter->fetchSubscriptionMetadata($subscription);
			} catch (\Throwable $e) {
				// The episode check below records why the feed can't be read
				$this->logger->warning('Couldn’t read an imported podcast’s details: ' . $e->getMessage(), [
					'userId' => $userId, 'subscriptionId' => $id,
				]);
			}
			$this->refresher->refresh([$subscription], force: true);
		}
	}
}
