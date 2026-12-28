<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\TrackTags;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TrackTagsTest extends TestCase {
	/** @return array<string, array{?string, ?int}> */
	public static function positions(): array {
		return [
			'plain' => ['3', 3],
			'of total' => ['3/12', 3],
			'zero padded' => ['03', 3],
			'padded of total' => [' 02/02', 2],
			'zero' => ['0', null],
			'not a number' => ['A', null],
			'missing' => [null, null],
		];
	}

	#[DataProvider('positions')]
	public function testPosition(?string $value, ?int $expected): void {
		$this->assertSame($expected, TrackTags::position($value));
	}

	public function testReadsMp3DiscAndTrackFromId3v2(): void {
		$tags = new TrackTags(['tags' => ['id3v2' => ['track_number' => ['7/14'], 'part_of_a_set' => ['2/2']]]]);
		$this->assertSame(7, $tags->trackNumber());
		$this->assertSame(2, $tags->discNumber());
	}

	public function testReadsFlacFromVorbisComments(): void {
		$tags = new TrackTags(['tags' => ['vorbiscomment' => [
			'title' => ['Song'], 'tracknumber' => ['04'], 'discnumber' => ['1'],
		]]]);
		$this->assertSame('Song', $tags->text('title'));
		$this->assertSame(4, $tags->trackNumber());
		$this->assertSame(1, $tags->discNumber());
	}

	public function testFallsBackToMergedComments(): void {
		$tags = new TrackTags(['comments' => ['track_number' => [9], 'disc_number' => ['3']]]);
		$this->assertSame(9, $tags->trackNumber());
		$this->assertSame(3, $tags->discNumber());
	}

	public function testReadsReplayGainFromGetId3OrTextTags(): void {
		$parsed = new TrackTags(['replay_gain' => ['track' => ['adjustment' => -7.894], 'album' => ['adjustment' => -6.5]]]);
		$this->assertSame(-7.89, $parsed->replayGain('track'));
		$this->assertSame(-6.5, $parsed->replayGain('album'));

		$text = new TrackTags(['tags' => ['vorbiscomment' => ['replaygain_track_gain' => ['+2.31 dB']]]]);
		$this->assertSame(2.31, $text->replayGain('track'));
		$this->assertNull($text->replayGain('album'));
	}

	public function testReadsEmbeddedLyrics(): void {
		$mp3 = new TrackTags(['tags' => ['id3v2' => ['unsynchronised_lyric' => ["Line one\nLine two"]]]]);
		$this->assertSame("Line one\nLine two", $mp3->lyrics());
		$flac = new TrackTags(['tags' => ['vorbiscomment' => ['lyrics' => ['[00:01.00]Hi']]]]);
		$this->assertSame('[00:01.00]Hi', $flac->lyrics());
	}

	public function testMissingTagsAreNull(): void {
		$tags = new TrackTags(['tags' => ['id3v2' => ['title' => ['']]]]);
		$this->assertNull($tags->text('title'));
		$this->assertNull($tags->trackNumber());
		$this->assertNull($tags->discNumber());
	}
}
