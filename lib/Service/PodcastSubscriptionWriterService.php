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
}
