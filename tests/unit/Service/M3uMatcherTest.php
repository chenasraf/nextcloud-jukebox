<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\M3uMatcher;
use PHPUnit\Framework\TestCase;

class M3uMatcherTest extends TestCase {
	private M3uMatcher $matcher;

	protected function setUp(): void {
		parent::setUp();
		$this->matcher = new M3uMatcher([
			['type' => 'track', 'id' => 1, 'path' => 'Music/Eminem/Album/01 Renaissance.mp3', 'title' => 'Renaissance', 'artist' => 'Eminem'],
			['type' => 'track', 'id' => 2, 'path' => 'Music/A/Album One/01 Intro.mp3', 'title' => 'Intro', 'artist' => 'A'],
			['type' => 'track', 'id' => 3, 'path' => 'Music/B/Album Two/01 Intro.mp3', 'title' => 'Intro', 'artist' => 'B'],
			['type' => 'track', 'id' => 4, 'path' => 'Music/Eminem/Album/02 Habits.mp3', 'title' => 'Habits', 'artist' => 'Eminem & White Gold', 'albumArtist' => 'Eminem'],
			['type' => 'video', 'id' => 9, 'path' => 'Videos/clip.mp4', 'title' => 'Clip', 'artist' => null],
		], ['https://radio.example/stream' => ['type' => 'radio', 'id' => 'uuid-1']]);
	}

	private function find(string $location, ?string $title = null): ?array {
		return $this->matcher->match(['location' => $location, 'title' => $title, 'duration' => null]);
	}

	public function testSamePathInTheUsersFiles(): void {
		$this->assertSame(['type' => 'track', 'id' => '1'], $this->find('Music/Eminem/Album/01 Renaissance.mp3'));
	}

	public function testPathFromAnotherComputer(): void {
		$this->assertSame(['type' => 'track', 'id' => '1'], $this->find('C:\\Users\\me\\Music\\Eminem\\Album\\01 Renaissance.mp3'));
		$this->assertSame(['type' => 'track', 'id' => '3'], $this->find('/home/me/Music/B/Album Two/01 Intro.mp3'));
	}

	public function testRelativeAndEncodedPaths(): void {
		$this->assertSame(['type' => 'track', 'id' => '2'], $this->find('../A/Album%20One/01%20Intro.mp3'));
		$this->assertSame(['type' => 'video', 'id' => '9'], $this->find('clip.mp4'));
	}

	public function testAmbiguousNameNeedsAFolderInCommon(): void {
		$this->assertNull($this->find('01 Intro.mp3'));
	}

	public function testFallsBackToTheExtinfTitle(): void {
		$this->assertSame(['type' => 'track', 'id' => '1'], $this->find('somewhere/else/track.mp3', 'Eminem - Renaissance'));
		$this->assertSame(['type' => 'track', 'id' => '4'], $this->find('elsewhere/habits.mp3', 'Eminem - Habits'), 'by the album artist');
	}

	public function testStreamAddresses(): void {
		$this->assertSame(['type' => 'radio', 'id' => 'uuid-1'], $this->find('https://radio.example/stream'));
		$this->assertNull($this->find('https://unknown.example/stream'));
	}
}
