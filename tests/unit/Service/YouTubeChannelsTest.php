<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\YouTubeChannels;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class YouTubeChannelsTest extends TestCase {
	private const ID = 'UC4QobU6STFB0P71PMvOGN5A';

	/**
	 * @return array<string, array{string, array{id: ?string, page: ?string}|null}>
	 */
	public static function links(): array {
		return [
			'channel link' => ['https://www.youtube.com/channel/' . self::ID, ['id' => self::ID, 'page' => null]],
			'channel tab' => ['https://www.youtube.com/channel/' . self::ID . '/videos', ['id' => self::ID, 'page' => null]],
			'bare id' => [' ' . self::ID . ' ', ['id' => self::ID, 'page' => null]],
			'feed' => ['https://www.youtube.com/feeds/videos.xml?channel_id=' . self::ID, ['id' => self::ID, 'page' => null]],
			'handle' => ['https://www.youtube.com/@jawed', ['id' => null, 'page' => 'https://www.youtube.com/@jawed']],
			'handle tab' => ['youtube.com/@jawed/videos', ['id' => null, 'page' => 'https://www.youtube.com/@jawed']],
			'bare handle' => ['@jawed', ['id' => null, 'page' => 'https://www.youtube.com/@jawed']],
			'mobile handle' => ['https://m.youtube.com/@jawed', ['id' => null, 'page' => 'https://www.youtube.com/@jawed']],
			'custom' => ['https://www.youtube.com/c/SomeName', ['id' => null, 'page' => 'https://www.youtube.com/c/SomeName']],
			'user' => ['https://www.youtube.com/user/someone', ['id' => null, 'page' => 'https://www.youtube.com/user/someone']],
			'video' => ['https://www.youtube.com/watch?v=jNQXAC9IVRw', null],
			'bad channel id' => ['https://www.youtube.com/channel/UCnope', null],
			'other site' => ['https://example.com/@jawed', null],
		];
	}

	/**
	 * @param array{id: ?string, page: ?string}|null $expected
	 */
	#[DataProvider('links')]
	public function testParseLink(string $link, ?array $expected): void {
		$this->assertSame($expected, YouTubeChannels::parseLink($link));
	}

	public function testParseFeed(): void {
		$xml = <<<XML
			<?xml version="1.0" encoding="UTF-8"?>
			<feed xmlns:yt="http://www.youtube.com/xml/schemas/2015" xmlns:media="http://search.yahoo.com/mrss/" xmlns="http://www.w3.org/2005/Atom">
			 <title>jawed</title>
			 <entry>
			  <id>yt:video:jNQXAC9IVRw</id>
			  <yt:videoId>jNQXAC9IVRw</yt:videoId>
			  <title>Me at the zoo</title>
			  <published>2005-04-24T03:31:52+00:00</published>
			 </entry>
			 <entry>
			  <yt:videoId>not-a-video-id</yt:videoId>
			  <title>Broken</title>
			 </entry>
			</feed>
			XML;

		$this->assertSame([
			'title' => 'jawed',
			'videos' => [
				['videoId' => 'jNQXAC9IVRw', 'title' => 'Me at the zoo', 'published' => 1114313512],
			],
		], YouTubeChannels::parseFeed($xml));
	}

	public function testParseFeedRefusesWhatIsntXml(): void {
		$this->assertNull(YouTubeChannels::parseFeed('<html><body>Consent'));
	}
}
