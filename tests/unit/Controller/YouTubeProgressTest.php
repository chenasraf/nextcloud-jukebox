<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Tests\Unit\Controller;

use OCA\Jukebox\Controller\YouTubeController;
use OCA\Jukebox\Db\PlaylistItemMapper;
use OCA\Jukebox\Db\YouTubeChannelMapper;
use OCA\Jukebox\Db\YouTubeVideo;
use OCA\Jukebox\Db\YouTubeVideoMapper;
use OCA\Jukebox\Service\YouTube;
use OCA\Jukebox\Service\YouTubeChannels;
use OCA\Jukebox\Service\YouTubeNotifications;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class YouTubeProgressTest extends TestCase {
	private YouTubeVideo $video;
	private YouTubeController $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->video = new YouTubeVideo();
		$this->video->setDuration(100);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$mapper = $this->createMock(YouTubeVideoMapper::class);
		$mapper->method('find')->willReturn($this->video);

		$this->controller = new YouTubeController(
			'jukebox',
			$this->createMock(IRequest::class),
			$session,
			$mapper,
			$this->createMock(YouTube::class),
			$this->createMock(PlaylistItemMapper::class),
			$this->createMock(YouTubeChannelMapper::class),
			$this->createMock(YouTubeChannels::class),
			$this->createMock(YouTubeNotifications::class),
		);
	}

	public function testAPlaceAtTheStartIsKeptRatherThanCountedAsWatched(): void {
		$response = $this->controller->saveProgress(1, 0);

		$this->assertSame(['position' => 0], $response->getData());
		$this->assertNotNull($this->video->getWatchedAt());
	}

	public function testAPlacePartwayIsKept(): void {
		$this->assertSame(['position' => 40], $this->controller->saveProgress(1, 40)->getData());
	}

	public function testNearTheEndCountsAsWatched(): void {
		$this->assertSame(['position' => null], $this->controller->saveProgress(1, 95)->getData());
	}
}
