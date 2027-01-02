<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\Db\PodcastSubscription;
use OCA\Jukebox\Db\PodcastSubscriptionMapper;

class PodcastSubscriptionWriterService {
	public function __construct(
		private PodcastSubscriptionMapper $subMapper,
		private PodcastFeedParserService $parser,
	) {
	}

	public function fetchSubscriptionMetadata(PodcastSubscription $subscription): void {
		$url = $subscription->getUrl();
		if ($url === null || $url === '') {
			return;
		}
		$feed = $this->parser->parseSubscriptionMetadata($url);

		$hasImage = ($subscription->getImage() ?? '') !== '';
		// Not every feed has artwork
		$imageBase64 = !$hasImage && $feed['imageUrl'] !== null ? $this->parser->fetchImageBase64($feed['imageUrl']) : null;
		$now = new \DateTime();

		$subscription->setUpdated($now);
		$subscription->setTitle($feed['title']);
		$subscription->setAuthor($feed['author']);
		$subscription->setDescription($feed['description']);
		if (!$hasImage && $imageBase64 !== null && $imageBase64 !== '') {
			$subscription->setImage($imageBase64);
		}
		$this->subMapper->update($subscription);
	}

	/**
	 * Whether the podcast never got its name from its feed, as happens to one
	 * added in bulk while its feed was down
	 */
	public static function lacksDetails(PodcastSubscription $subscription): bool {
		return ($subscription->getTitle() ?? '') === '';
	}

	/**
	 * Whether the feed's details could add anything to the subscription
	 */
	public static function lacksDetailsOrCover(PodcastSubscription $subscription): bool {
		return self::lacksDetails($subscription) || ($subscription->getImage() ?? '') === '';
	}

	/**
	 * Fills in the details the subscription lacks from its feed's, leaving
	 * those it has alone. Doesn't save the subscription.
	 *
	 * @param array{title: string|null, description: string|null, link: string|null, author: string|null, imageUrl: string|null} $feed
	 * @param string|null $imageBase64 The feed's cover when already downloaded, '' when that failed
	 * @return string|null The cover as downloaded here or passed in ('' for a failed download), to reuse for other subscribers
	 */
	public function fillMissingDetails(PodcastSubscription $subscription, array $feed, ?string $imageBase64 = null): ?string {
		if (self::lacksDetails($subscription) && ($feed['title'] ?? '') !== '') {
			$subscription->setTitle($feed['title']);
			if (($subscription->getAuthor() ?? '') === '') {
				$subscription->setAuthor($feed['author']);
			}
			if (($subscription->getDescription() ?? '') === '') {
				$subscription->setDescription($feed['description']);
			}
			$subscription->setUpdated(new \DateTime());
		}
		if (($subscription->getImage() ?? '') === '' && $feed['imageUrl'] !== null) {
			$imageBase64 ??= $this->parser->fetchImageBase64($feed['imageUrl']) ?? '';
			if ($imageBase64 !== '') {
				$subscription->setImage($imageBase64);
			}
		}
		return $imageBase64;
	}
}
