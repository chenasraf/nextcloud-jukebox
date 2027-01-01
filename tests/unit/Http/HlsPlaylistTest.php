<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Http;

use OCA\Jukebox\Http\HlsPlaylist;
use PHPUnit\Framework\TestCase;

class HlsPlaylistTest extends TestCase {
	private const URL = 'http://cdn.example/live/6music/6music-audio=320000.m3u8?_t=1';

	public function testTellsHlsByTypeOrAddress(): void {
		$this->assertTrue(HlsPlaylist::is('application/vnd.apple.mpegurl', 'http://x/stream'));
		$this->assertTrue(HlsPlaylist::is('Application/X-MpegURL; charset=utf-8', 'http://x/stream'));
		$this->assertTrue(HlsPlaylist::is('application/octet-stream', 'http://x/live.m3u8?x=1'));
		$this->assertFalse(HlsPlaylist::is('audio/mpeg', 'http://x/live.m3u8'), 'audio is audio, whatever the address says');
		$this->assertFalse(HlsPlaylist::is('audio/aacp', 'http://x/stream'));
	}

	public function testMakesEveryAddressAbsolute(): void {
		$playlist = implode("\n", [
			'#EXTM3U',
			'#EXT-X-TARGETDURATION:6',
			'#EXT-X-KEY:METHOD=AES-128,URI="key.bin",IV=0x1',
			'#EXT-X-MAP:URI="/init/init.mp4"',
			'#EXTINF:6.4, no desc',
			'6music-audio=320000-281064318.ts',
			'#EXTINF:6.4, no desc',
			'https://other.example/seg.ts',
			'',
		]);

		$this->assertSame(implode("\n", [
			'#EXTM3U',
			'#EXT-X-TARGETDURATION:6',
			'#EXT-X-KEY:METHOD=AES-128,URI="http://cdn.example/live/6music/key.bin",IV=0x1',
			'#EXT-X-MAP:URI="http://cdn.example/init/init.mp4"',
			'#EXTINF:6.4, no desc',
			'http://cdn.example/live/6music/6music-audio=320000-281064318.ts',
			'#EXTINF:6.4, no desc',
			'https://other.example/seg.ts',
			'',
		]), HlsPlaylist::absolute($playlist, self::URL));
	}

	public function testMakesVariantPlaylistsAbsolute(): void {
		$master = "#EXTM3U\r\n#EXT-X-MEDIA:TYPE=AUDIO,GROUP-ID=\"a\",URI=\"audio/en.m3u8\"\r\n#EXT-X-STREAM-INF:BANDWIDTH=128000\r\nlow/index.m3u8\r\n";

		$this->assertSame(
			"#EXTM3U\n#EXT-X-MEDIA:TYPE=AUDIO,GROUP-ID=\"a\",URI=\"http://cdn.example/live/6music/audio/en.m3u8\"\n#EXT-X-STREAM-INF:BANDWIDTH=128000\nhttp://cdn.example/live/6music/low/index.m3u8\n",
			HlsPlaylist::absolute($master, self::URL),
		);
	}
}
