<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\AppInfo\Application;
use OCA\Jukebox\Db\PodcastEpisode;
use OCA\Jukebox\Db\PodcastSubscription;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Notification\IManager;

/**
 * Tells listeners about new episodes through Nextcloud's notifications: one
 * notification for each check that finds any, all cleared when the listener
 * opens the podcast.
 */
class PodcastNotifications {
	public const SUBJECT_NEW_EPISODES = 'new_episodes';
	public const OBJECT_TYPE = 'podcast';
	/** Episodes published longer ago are a feed adding old ones, not news */
	private const RECENT_SECONDS = 7 * 24 * 3600;

	public function __construct(
		private IManager $manager,
		private ITimeFactory $time,
	) {
	}

	/**
	 * @param list<PodcastEpisode> $added Episodes just stored for the first time
	 */
	public function newEpisodes(PodcastSubscription $subscription, array $added): void {
		if (!$subscription->getNotifyNewEpisodes() || !$subscription->getSubscribed()) {
			return;
		}
		$now = $this->time->getTime();
		$recent = array_values(array_filter(
			$added,
			fn (PodcastEpisode $e) => ($e->getPubDate()?->getTimestamp() ?? $now) >= $now - self::RECENT_SECONDS,
		));
		if ($recent === []) {
			return;
		}
		usort($recent, fn (PodcastEpisode $a, PodcastEpisode $b)
			=> ($b->getPubDate()?->getTimestamp() ?? 0) <=> ($a->getPubDate()?->getTimestamp() ?? 0));

		$notification = $this->manager->createNotification();
		$notification->setApp(Application::APP_ID)
			->setUser((string)$subscription->getUserId())
			->setObject(self::OBJECT_TYPE, (string)$subscription->getId())
			->setDateTime(new \DateTime('@' . $now))
			->setSubject(self::SUBJECT_NEW_EPISODES, [
				'podcast' => (string)$subscription->getTitle(),
				'episode' => (string)$recent[0]->getTitle(),
				'count' => count($recent),
				'subscriptionId' => $subscription->getId(),
			]);
		$this->manager->notify($notification);
	}

	/**
	 * Clears a podcast's notification, e.g. once the listener opens the podcast
	 */
	public function dismiss(string $userId, int $subscriptionId): void {
		$notification = $this->manager->createNotification();
		$notification->setApp(Application::APP_ID)
			->setUser($userId)
			->setObject(self::OBJECT_TYPE, (string)$subscriptionId);
		$this->manager->markProcessed($notification);
	}
}
