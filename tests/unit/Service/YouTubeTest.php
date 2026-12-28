<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Db\YouTubeVideoMapper;
use OCA\Jukebox\Service\YouTube;
use OCA\Jukebox\Service\YouTubeException;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class YouTubeTest extends TestCase {
	/**
	 * @return array<string, array{string, ?string}>
	 */
	public static function links(): array {
		return [
			'watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
			'watch with more parameters' => ['https://www.youtube.com/watch?list=PL1&v=dQw4w9WgXcQ&t=42s', 'dQw4w9WgXcQ'],
			'no scheme' => ['youtube.com/watch?v=dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
			'mobile' => ['https://m.youtube.com/watch?v=dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
			'music' => ['https://music.youtube.com/watch?v=dQw4w9WgXcQ&feature=share', 'dQw4w9WgXcQ'],
			'short link' => ['https://youtu.be/dQw4w9WgXcQ?si=abc', 'dQw4w9WgXcQ'],
			'shorts' => ['https://www.youtube.com/shorts/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
			'live' => ['https://www.youtube.com/live/dQw4w9WgXcQ?feature=share', 'dQw4w9WgXcQ'],
			'embed' => ['https://www.youtube.com/embed/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
			'no-cookie embed' => ['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
			'bare id' => ['  dQw4w9WgXcQ ', 'dQw4w9WgXcQ'],
			'channel' => ['https://www.youtube.com/@somechannel', null],
			'playlist' => ['https://www.youtube.com/playlist?list=PL123', null],
			'other site' => ['https://example.com/watch?v=dQw4w9WgXcQ', null],
			'look-alike host' => ['https://notyoutube.com/watch?v=dQw4w9WgXcQ', null],
			'id too short' => ['https://youtu.be/abc', null],
			'empty' => ['', null],
		];
	}

	#[DataProvider('links')]
	public function testVideoId(string $link, ?string $expected): void {
		$this->assertSame($expected, YouTube::videoId($link));
	}

	public function testAddFillsDetailsFromOEmbed(): void {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getBody')->willReturn(json_encode([
			'title' => 'A video',
			'author_name' => 'A channel',
			'author_url' => 'https://www.youtube.com/@achannel',
			'thumbnail_url' => 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg',
		]));
		$mapper = $this->createMock(YouTubeVideoMapper::class);
		$mapper->method('findByVideoId')->willReturn(null);
		$mapper->expects($this->once())->method('insert')->willReturnArgument(0);

		$video = (new YouTube($this->clientReturning($response), $mapper, $this->l10n()))->add('alice', 'https://youtu.be/dQw4w9WgXcQ');

		$this->assertSame('alice', $video->getUserId());
		$this->assertSame('dQw4w9WgXcQ', $video->getVideoId());
		$this->assertSame('A video', $video->getTitle());
		$this->assertSame('A channel', $video->getChannelName());
		$this->assertSame('https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', $video->getThumbnailUrl());
	}

	public function testAddRefusesVideosThatCantBeEmbedded(): void {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(401);
		$mapper = $this->createMock(YouTubeVideoMapper::class);
		$mapper->method('findByVideoId')->willReturn(null);
		$mapper->expects($this->never())->method('insert');

		$this->expectException(YouTubeException::class);
		(new YouTube($this->clientReturning($response), $mapper, $this->l10n()))->add('alice', 'dQw4w9WgXcQ');
	}

	public function testAddRefusesOtherLinks(): void {
		$mapper = $this->createMock(YouTubeVideoMapper::class);
		$mapper->expects($this->never())->method('insert');

		$this->expectException(YouTubeException::class);
		(new YouTube($this->createMock(IClientService::class), $mapper, $this->l10n()))->add('alice', 'https://example.com');
	}

	private function l10n(): IL10N {
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		return $l;
	}

	private function clientReturning(IResponse $response): IClientService {
		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturn($response);
		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($client);
		return $service;
	}
}
