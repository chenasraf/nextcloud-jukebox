<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\Lyrics;
use PHPUnit\Framework\TestCase;

class LyricsTest extends TestCase {
	public function testParsesTimedLinesInTimeOrder(): void {
		$lrc = "[ar:Someone]\n[ti:A Song]\n[00:12.50]First line\n[00:05]Intro\n[01:02.123][02:00.1]Chorus\n";

		$this->assertSame([
			'synced' => true,
			'lines' => [
				['time' => 5000, 'text' => 'Intro'],
				['time' => 12500, 'text' => 'First line'],
				['time' => 62123, 'text' => 'Chorus'],
				['time' => 120100, 'text' => 'Chorus'],
			],
		], Lyrics::parse($lrc));
	}

	public function testOffsetShiftsLinesEarlier(): void {
		$parsed = Lyrics::parse("[offset:+500]\r\n[00:10.00]Line\r\n[00:00.20]Start");
		$this->assertSame([['time' => 0, 'text' => 'Start'], ['time' => 9500, 'text' => 'Line']], $parsed['lines'] ?? null);
	}

	public function testPlainLyricsKeepVerseBreaks(): void {
		$parsed = Lyrics::parse("\n\nVerse one\nstill one\n\nVerse two\n\n");
		$this->assertSame([
			'synced' => false,
			'lines' => [
				['time' => null, 'text' => 'Verse one'],
				['time' => null, 'text' => 'still one'],
				['time' => null, 'text' => ''],
				['time' => null, 'text' => 'Verse two'],
			],
		], $parsed);
	}

	public function testNoWordsIsNull(): void {
		$this->assertNull(Lyrics::parse("  \n[ar:Only tags]\n"));
	}
}
