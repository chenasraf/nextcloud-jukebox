<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\Db\PodcastEpisodeMapper;
use OCA\Jukebox\Db\PodcastSubscription;
use OCA\Jukebox\Db\PodcastSubscriptionMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;

/**
 * Checks podcast feeds for new episodes.
 *
 * Subscriptions to the same feed are checked with one download. A feed
 * checked within the interval is skipped; an unchanged one costs one
 * conditional request; a failing one keeps its episodes and records why.
 */
class PodcastRefresher {
	/** How often the background job checks each feed */
	public const INTERVAL_SECONDS = 3600;
	/** The shortest gap between checks of one feed, even when asked to refresh */
	public const MIN_INTERVAL_SECONDS = 60;

	public function __construct(
		private PodcastFeedFetcher $fetcher,
		private PodcastFeedParserService $parser,
		private PodcastEpisodeWriterService $writer,
		private PodcastSubscriptionMapper $subMapper,
		private ITimeFactory $time,
		private LoggerInterface $logger,
		private PodcastEpisodeMapper $episodeMapper,
		private PodcastNotifications $notifications,
	) {
	}

	/**
	 * @param list<PodcastSubscription> $subscriptions
	 * @param bool $force Check even within the interval (still not within MIN_INTERVAL_SECONDS)
	 * @param int|null $timeout Seconds to wait for each feed; the fetcher's default when null
	 * @return int Feeds downloaded or checked
	 */
	public function refresh(array $subscriptions, bool $force = false, ?int $timeout = null): int {
		$byUrl = [];
		foreach ($subscriptions as $sub) {
			$url = (string)$sub->getUrl();
			if ($url !== '' && (string)$sub->getUserId() !== '') {
				$byUrl[$url][] = $sub;
			}
		}

		$checked = 0;
		$now = $this->time->getTime();
		$minGap = $force ? self::MIN_INTERVAL_SECONDS : self::INTERVAL_SECONDS;
		foreach ($byUrl as $url => $group) {
			// Due when any subscriber hasn't been checked within the gap
			$lastChecked = min(array_map(fn (PodcastSubscription $s) => $s->getLastFetchedAt() ?? 0, $group));
			if ($now - $lastChecked < $minGap) {
				continue;
			}
			$this->refreshFeed($url, $group, $now, $timeout);
			$checked++;
		}
		return $checked;
	}

	/**
	 * @param non-empty-list<PodcastSubscription> $group Every subscription to this feed
	 */
	private function refreshFeed(string $url, array $group, int $now, ?int $timeout): void {
		// Ask "changed since?" only when every subscriber has the same copy
		$etags = array_unique(array_map(fn (PodcastSubscription $s) => $s->getEtag() ?? '', $group));
		$modified = array_unique(array_map(fn (PodcastSubscription $s) => $s->getLastModified() ?? '', $group));
		$sameCopy = count($etags) === 1 && count($modified) === 1;

		try {
			$result = $this->fetcher->fetch(
				$url,
				$sameCopy ? ($group[0]->getEtag()) : null,
				$sameCopy ? ($group[0]->getLastModified()) : null,
				$timeout,
			);
			$episodes = $result->changed ? $this->parser->parseEpisodesFromXml((string)$result->body) : null;
		} catch (\Throwable $e) {
			$this->logger->warning('Could not check a podcast feed', ['url' => $url, 'exception' => $e]);
			foreach ($group as $sub) {
				$sub->setLastFetchedAt($now);
				$sub->setLastFetchError(mb_substr($e->getMessage(), 0, 500));
				$this->subMapper->update($sub);
			}
			return;
		}

		foreach ($group as $sub) {
			try {
				if ($episodes !== null) {
					// A podcast's first check fills in its back catalogue: nothing to announce
					$announce = $sub->getLastFetchedAt() !== null && $this->episodeMapper->hasEpisodes((string)$sub->getUserId(), $sub->getId());
					$added = [];
					$this->writer->storeEpisodes((string)$sub->getUserId(), $sub, $episodes, $added);
					if ($announce && $added !== null && $added !== []) {
						$this->notifications->newEpisodes($sub, $added);
					}
					$sub->setEtag($result->etag);
					$sub->setLastModified($result->lastModified);
				}
				$sub->setLastFetchedAt($now);
				$sub->setLastFetchError(null);
				$this->subMapper->update($sub);
			} catch (\Throwable $e) {
				$this->logger->error('Could not store podcast episodes', [
					'url' => $url, 'subscriptionId' => $sub->getId(), 'exception' => $e,
				]);
			}
		}
	}
}
