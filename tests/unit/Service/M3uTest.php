<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\M3u;
use PHPUnit\Framework\TestCase;

class M3uTest extends TestCase {
	public function testParsesExtendedM3u(): void {
		$text = "\xEF\xBB\xBF#EXTM3U\r\n#EXTINF:98,Eminem - Renaissance\r\nMusic/Eminem/01 Renaissance.mp3\r\n\r\n#EXTINF:-1,Some Radio\r\nhttps://radio.example/stream\r\n../Other/plain.flac\r\n#PLAYLIST:ignored\r\n";

		$this->assertSame([
			['location' => 'Music/Eminem/01 Renaissance.mp3', 'title' => 'Eminem - Renaissance', 'duration' => 98],
			['location' => 'https://radio.example/stream', 'title' => 'Some Radio', 'duration' => null],
			['location' => '../Other/plain.flac', 'title' => null, 'duration' => null],
		], M3u::parse($text));
	}

	public function testReadsWindows1252(): void {
		$this->assertSame('Beyoncé - Halo', M3u::parse("#EXTINF:1,Beyonc\xE9 - Halo\nhalo.mp3\n")[0]['title']);
	}

	public function testBuildRoundTrips(): void {
		$entries = [
			['location' => 'Music/A/one.mp3', 'title' => 'A - One', 'duration' => 200],
			['location' => 'https://x.example/s', 'title' => "Two\nLines", 'duration' => null],
		];
		$this->assertSame([
			['location' => 'Music/A/one.mp3', 'title' => 'A - One', 'duration' => 200],
			['location' => 'https://x.example/s', 'title' => 'Two Lines', 'duration' => null],
		], M3u::parse(M3u::build($entries)));
	}
}
