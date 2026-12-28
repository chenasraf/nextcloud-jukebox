<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Http;

use OCA\Jukebox\Http\RemoteMedia;
use PHPUnit\Framework\TestCase;

class RemoteMediaTest extends TestCase {
	public function testResolvesRedirectLocations(): void {
		$this->assertSame('https://cdn.example/a.mp3', RemoteMedia::resolve('https://t.example/x', 'https://cdn.example/a.mp3'));
		$this->assertSame('http://cdn.example/a.mp3', RemoteMedia::resolve('http://t.example/x', '//cdn.example/a.mp3'));
		$this->assertSame('https://t.example:8443/b/c.mp3', RemoteMedia::resolve('https://t.example:8443/a/x?q=1', '/b/c.mp3'));
		$this->assertSame('https://t.example/a/c.mp3', RemoteMedia::resolve('https://t.example/a/x', 'c.mp3'));
	}
}
