<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Tests\Unit\Service\Audiobook;

use OCA\Jukebox\Service\Audiobook\Mp4Chapters;
use PHPUnit\Framework\TestCase;

final class Mp4ChaptersTest extends TestCase {
	private string $path;

	protected function setUp(): void {
		$this->path = (string)tempnam(sys_get_temp_dir(), 'jbmp4');
	}

	protected function tearDown(): void {
		@unlink($this->path);
	}

	public function testReadsTheTextTrackTheAudioPointsTo(): void {
		file_put_contents($this->path, $this->movie([
			['Opening Credits', 62_583],
			['Chapter One - The Worst Birthday', 1_046_458],
			['Kapitel Zwei – Dobbys Warnung', 1_234_334],
		]));

		$chapters = $this->read();

		$this->assertSame(['Opening Credits', 'Chapter One - The Worst Birthday', 'Kapitel Zwei – Dobbys Warnung'], array_column($chapters, 'title'));
		$this->assertEqualsWithDelta([0.0, 62.583, 1109.041], array_column($chapters, 'timestamp'), 0.0005);
	}

	public function testFileWithoutATextTrackHasNoChapters(): void {
		file_put_contents($this->path, self::atom('ftyp', 'M4B ') . self::atom('moov', self::audioTrack(null)));

		$this->assertSame([], $this->read());
	}

	public function testUnreadableFilesHaveNoChapters(): void {
		file_put_contents($this->path, "\x00\x00\x00\xFFmoov" . 'short');

		$this->assertSame([], $this->read());
	}

	/** @return list<array{timestamp: float, title: string}> */
	private function read(): array {
		$handle = fopen($this->path, 'rb');
		$this->assertIsResource($handle);
		try {
			return (new Mp4Chapters())->read($handle, (int)filesize($this->path));
		} finally {
			fclose($handle);
		}
	}

	/**
	 * An audio track pointing at a text track whose samples sit in mdat after
	 * the movie header, one chunk per sample, durations in milliseconds
	 *
	 * @param list<array{0: string, 1: int}> $chapters Title and duration
	 */
	private function movie(array $chapters): string {
		$samples = array_map(fn (array $c) => pack('n', strlen($c[0])) . $c[0] . self::atom('encd', "\x00\x00\x01\x00"), $chapters);
		$ftyp = self::atom('ftyp', 'M4B ');

		// The chunk offsets depend on the header's size, which doesn't depend on their values
		$header = fn (array $offsets) => self::atom('moov', self::audioTrack(2) . self::textTrack(2, $chapters, $samples, $offsets));
		$mdatStart = strlen($ftyp) + strlen($header(array_fill(0, count($samples), 0))) + 8;
		$offsets = [];
		$at = $mdatStart;
		foreach ($samples as $sample) {
			$offsets[] = $at;
			$at += strlen($sample);
		}
		return $ftyp . $header($offsets) . self::atom('mdat', implode('', $samples));
	}

	private static function audioTrack(?int $chapterTrack): string {
		$tref = $chapterTrack === null ? '' : self::atom('tref', self::atom('chap', pack('N', $chapterTrack)));
		return self::atom('trak', self::tkhd(1) . $tref . self::atom('mdia', self::mdhd(44100) . self::hdlr('soun')));
	}

	/**
	 * @param list<array{0: string, 1: int}> $chapters
	 * @param list<string> $samples
	 * @param list<int> $offsets
	 */
	private static function textTrack(int $id, array $chapters, array $samples, array $offsets): string {
		$stts = pack('NN', 0, count($chapters)) . implode('', array_map(fn (array $c) => pack('NN', 1, $c[1]), $chapters));
		$stsz = pack('NNN', 0, 0, count($samples)) . implode('', array_map(fn (string $s) => pack('N', strlen($s)), $samples));
		$stsc = pack('NN', 0, 1) . pack('NNN', 1, 1, 1);
		$co64 = pack('NN', 0, count($offsets)) . implode('', array_map(fn (int $o) => pack('J', $o), $offsets));
		$stbl = self::atom('stbl', self::atom('stts', $stts) . self::atom('stsz', $stsz) . self::atom('stsc', $stsc) . self::atom('co64', $co64));
		return self::atom('trak', self::tkhd($id) . self::atom('mdia', self::mdhd(1000) . self::hdlr('text') . self::atom('minf', $stbl)));
	}

	private static function tkhd(int $id): string {
		return self::atom('tkhd', pack('NNNN', 0, 0, 0, $id) . str_repeat("\x00", 68));
	}

	private static function mdhd(int $timescale): string {
		return self::atom('mdhd', pack('NNNN', 0, 0, 0, $timescale) . str_repeat("\x00", 8));
	}

	private static function hdlr(string $type): string {
		return self::atom('hdlr', pack('NN', 0, 0) . $type . str_repeat("\x00", 13));
	}

	private static function atom(string $name, string $body): string {
		return pack('N', 8 + strlen($body)) . $name . $body;
	}
}
