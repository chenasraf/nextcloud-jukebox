<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\Db\PodcastEpisode;
use OCA\Jukebox\Db\PodcastEpisodeMapper;
use OCA\Jukebox\Db\PodcastEpisodePlayMapper;
use OCA\Jukebox\Db\PodcastSubscription;
use OCA\Jukebox\Db\PodcastSubscriptionMapper;
use Psr\Log\LoggerInterface;

/**
 * Carries out each podcast's download settings: downloads episodes published
 * since automatic downloads were turned on, and removes played downloads past
 * the newest `keep_latest`.
 */
class PodcastDownloadManager {
	/** Downloads per run across all users, so one run can't take hours; the rest wait for the next */
	public const DOWNLOADS_PER_RUN = 5;

	public function __construct(
		private PodcastSubscriptionMapper $subscriptions,
		private PodcastEpisodeMapper $episodes,
		private PodcastEpisodePlayMapper $plays,
		private PodcastDownloader $downloader,
		private NextEpisodePicker $picker,
		private LoggerInterface $logger,
	) {
	}

	public function run(): void {
		$budget = self::DOWNLOADS_PER_RUN;
		foreach ($this->subscriptions->findWithManagedDownloads() as $subscription) {
			try {
				$budget -= $this->manage($subscription, $budget);
			} catch (\Throwable $e) {
				$this->logger->error('Managing podcast downloads failed', [
					'userId' => $subscription->getUserId(), 'subscriptionId' => $subscription->getId(), 'exception' => $e,
				]);
			}
		}
	}

	/**
	 * @param int $budget Most episodes to download
	 * @return int Episodes downloaded
	 */
	public function manage(PodcastSubscription $subscription, int $budget): int {
		$userId = (string)$subscription->getUserId();
		$episodes = $this->episodes->findBySubscription($userId, $subscription->getId());
		usort($episodes, fn (PodcastEpisode $a, PodcastEpisode $b)
			=> ($b->getPubDate()?->getTimestamp() ?? 0) <=> ($a->getPubDate()?->getTimestamp() ?? 0));
		$plays = $this->plays->findLatestPlays($userId, array_values(array_filter(array_map(
			fn (PodcastEpisode $e) => $e->getGuid(), $episodes,
		), fn (?string $g) => $g !== null && $g !== '')));
		$finished = function (PodcastEpisode $episode) use ($plays): bool {
			$play = $plays[(string)$episode->getGuid()] ?? null;
			return $play !== null && $this->picker->isFinished($episode, $play);
		};

		$downloaded = 0;
		$since = $subscription->getAutoDownloadSince();
		$keep = $subscription->getKeepLatest();
		if ($since !== null) {
			// Never download more than are kept
			$candidates = $keep > 0 ? array_slice($episodes, 0, $keep) : $episodes;
			foreach ($candidates as $episode) {
				if ($downloaded >= $budget) {
					break;
				}
				if (($episode->getPubDate()?->getTimestamp() ?? 0) < $since
					|| $episode->getDownloadFileId() !== null
					|| $episode->getDownloadSkipped() === true
					|| $finished($episode)) {
					continue;
				}
				try {
					$this->downloader->download($episode, $subscription);
					$downloaded++;
				} catch (\RuntimeException $e) {
					// Tried again on the next run; a feed that's down now may be back
					$this->logger->warning('Couldn’t download a podcast episode: ' . $e->getMessage(), [
						'userId' => $userId, 'episodeId' => $episode->getId(),
					]);
				}
			}
		}

		if ($keep > 0) {
			$withCopies = array_values(array_filter($episodes, fn (PodcastEpisode $e) => $e->getDownloadFileId() !== null));
			foreach (array_slice($withCopies, $keep) as $episode) {
				if ($finished($episode)) {
					$this->downloader->remove($episode, false);
				}
			}
		}

		return $downloaded;
	}
}
