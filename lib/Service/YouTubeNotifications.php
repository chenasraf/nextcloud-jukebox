<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\AppInfo\Application;
use OCA\Jukebox\Db\YouTubeChannel;
use OCA\Jukebox\Db\YouTubeVideo;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Notification\IManager;

/**
 * Tells listeners about new videos from the channels they asked to hear
 * about: one notification for each check that finds any, cleared when the
 * listener opens YouTube.
 */
class YouTubeNotifications {
	public const SUBJECT_NEW_VIDEOS = 'new_videos';
	public const OBJECT_TYPE = 'youtube_channel';
	/** Videos published longer ago are a feed showing old ones again, not news */
	private const RECENT_SECONDS = 7 * 24 * 3600;

	public function __construct(
		private IManager $manager,
		private ITimeFactory $time,
	) {
	}

	/**
	 * @param list<YouTubeVideo> $added Videos just stored for the first time
	 */
	public function newVideos(YouTubeChannel $channel, array $added): void {
		if (!$channel->getNotifyNewVideos()) {
			return;
		}
		$now = $this->time->getTime();
		$recent = array_values(array_filter(
			$added,
			fn (YouTubeVideo $v) => ($v->getPublished() ?? $now) >= $now - self::RECENT_SECONDS,
		));
		if ($recent === []) {
			return;
		}
		usort($recent, fn (YouTubeVideo $a, YouTubeVideo $b) => ($b->getPublished() ?? 0) <=> ($a->getPublished() ?? 0));

		$notification = $this->manager->createNotification();
		$notification->setApp(Application::APP_ID)
			->setUser($channel->getUserId())
			->setObject(self::OBJECT_TYPE, (string)$channel->getId())
			->setDateTime(new \DateTime('@' . $now))
			->setSubject(self::SUBJECT_NEW_VIDEOS, [
				'channel' => $channel->getTitle() ?? $channel->getChannelId(),
				'video' => (string)$recent[0]->getTitle(),
				'count' => count($recent),
				'videoId' => $recent[0]->getId(),
			]);
		$this->manager->notify($notification);
	}

	/**
	 * Clears a channel's notification: once the listener opens YouTube, or stops following it
	 */
	public function dismiss(string $userId, int $channelId): void {
		$notification = $this->manager->createNotification();
		$notification->setApp(Application::APP_ID)
			->setUser($userId)
			->setObject(self::OBJECT_TYPE, (string)$channelId);
		$this->manager->markProcessed($notification);
	}
}
