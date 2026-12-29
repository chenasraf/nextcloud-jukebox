<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Db\YouTubeChannel;
use OCA\Jukebox\Db\YouTubeVideo;
use OCA\Jukebox\Service\YouTubeNotifications;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;

final class YouTubeNotificationsTest extends TestCase {
	private const NOW = 1_800_000_000;

	public function testStaysQuietUnlessTheChannelOptedIn(): void {
		$manager = $this->createMock(IManager::class);
		$manager->expects($this->never())->method('notify');

		$this->notifications($manager)->newVideos($this->channel(false), [$this->video(1, 'Fresh', self::NOW - 60)]);
	}

	public function testOldVideosAreNotNews(): void {
		$manager = $this->createMock(IManager::class);
		$manager->expects($this->never())->method('notify');

		$this->notifications($manager)->newVideos($this->channel(true), [$this->video(1, 'Ancient', self::NOW - 30 * 86400)]);
	}

	public function testNamesTheNewestOfTheRecentVideos(): void {
		$notification = $this->createMock(INotification::class);
		foreach (['setApp', 'setUser', 'setObject', 'setDateTime'] as $method) {
			$notification->method($method)->willReturnSelf();
		}
		$notification->expects($this->once())->method('setSubject')->with(YouTubeNotifications::SUBJECT_NEW_VIDEOS, [
			'channel' => 'Some Channel',
			'video' => 'Newest',
			'count' => 2,
			'videoId' => 2,
		])->willReturnSelf();
		$manager = $this->createMock(IManager::class);
		$manager->method('createNotification')->willReturn($notification);
		$manager->expects($this->once())->method('notify')->with($notification);

		$this->notifications($manager)->newVideos($this->channel(true), [
			$this->video(1, 'Older', self::NOW - 3600),
			$this->video(2, 'Newest', self::NOW - 60),
			$this->video(3, 'Back catalogue', self::NOW - 60 * 86400),
		]);
	}

	private function notifications(IManager $manager): YouTubeNotifications {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		return new YouTubeNotifications($manager, $time);
	}

	private function channel(bool $notify): YouTubeChannel {
		$channel = new YouTubeChannel();
		$channel->setId(7);
		$channel->setUserId('alice');
		$channel->setChannelId('UCabcdefghijklmnopqrstuv');
		$channel->setTitle('Some Channel');
		$channel->setNotifyNewVideos($notify);
		return $channel;
	}

	private function video(int $id, string $title, int $published): YouTubeVideo {
		$video = new YouTubeVideo();
		$video->setId($id);
		$video->setTitle($title);
		$video->setPublished($published);
		return $video;
	}
}
