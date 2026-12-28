<?php

declare(strict_types=1);

namespace OCA\Jukebox\Service;

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

use DateTimeInterface;
use OCA\Jukebox\Db\PodcastEpisode;
use OCA\Jukebox\Db\PodcastEpisodeMapper;
use OCA\Jukebox\Db\PodcastSubscription;
use Psr\Log\LoggerInterface;

class PodcastEpisodeWriterService {
	public function __construct(
		private LoggerInterface $logger,
		private PodcastEpisodeMapper $epMapper,
	) {
	}

	/**
	 * Save or update episodes for a given podcast subscription
	 *
	 * @param string $userId The user ID
	 * @param PodcastSubscription $sub The podcast subscription
	 * @param array<int, array{
	 *     guid: string|null,
	 *     title: string|null,
	 *     pubDate: DateTimeInterface|null,
	 *     duration: int|null,
	 *     mediaUrl: string|null,
	 *     description: string|null,
	 *     chaptersUrl?: string|null,
	 *     chapters?: list<array{start: float, title: string, image: ?string, url: ?string}>|null
	 * }> $episodes Parsed episode data
	 *
	 * @param list<PodcastEpisode>|null $added Filled with the episodes that weren't stored before
	 * @return PodcastEpisode[]
	 */
	public function storeEpisodes(string $userId, PodcastSubscription $sub, array $episodes, ?array &$added = null): array {
		$results = [];
		foreach ($episodes as $data) {
			if (empty($data['guid'])) {
				$this->logger->debug('Skipping episode without GUID', ['subscriptionId' => $sub->getId()]);
				continue;
			}

			$existing = $this->epMapper->findInSubscriptionByGuid($userId, $sub->getId(), (string)$data['guid']);
			$ep = $existing ?? new PodcastEpisode();

			$this->logger->debug('Processing episode', [
				'guid' => $data['guid'],
				'title' => $data['title'],
				'subscriptionId' => $sub->getId(),
				'existing' => $existing ? 'yes' : 'no',
			]);

			$ep->setUserId($userId);
			$ep->setSubscriptionId((int)$sub->getId());
			$ep->setGuid((string)$data['guid']);
			$ep->setTitle($data['title']);
			$ep->setPubDate($data['pubDate'] instanceof \DateTimeInterface ? \DateTime::createFromInterface($data['pubDate']) : null);
			$ep->setDuration($data['duration']);
			$ep->setMediaUrl($data['mediaUrl']);
			$ep->setDescription($data['description']);
			$chaptersUrl = $data['chaptersUrl'] ?? null;
			if (isset($data['chapters'])) {
				$ep->setChapters((string)json_encode($data['chapters']));
			} elseif ($chaptersUrl !== $ep->getChaptersUrl()) {
				// A different chapters file: read it again when the episode is opened
				$ep->setChapters(null);
			}
			$ep->setChaptersUrl($chaptersUrl);

			if ($existing) {
				$this->epMapper->update($ep);
			} else {
				$this->epMapper->insert($ep);
				$added[] = $ep;
			}
			$results[] = $ep;
		}

		return $results;
	}
}
