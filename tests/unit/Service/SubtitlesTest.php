<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\Subtitles;
use PHPUnit\Framework\TestCase;

class SubtitlesTest extends TestCase {
	public function testConvertsSrtToWebVtt(): void {
		$srt = "\xEF\xBB\xBF1\r\n00:00:01,500 --> 00:00:03,250\r\nHello\r\n\r\n2\r\n00:01:02,000 --> 00:01:04,999\r\nThere, again\r\n";

		$this->assertSame(
			"WEBVTT\n\n1\n00:00:01.500 --> 00:00:03.250\nHello\n\n2\n00:01:02.000 --> 00:01:04.999\nThere, again\n",
			Subtitles::toWebVtt($srt, 'srt'),
		);
	}

	public function testConvertsWindows1252(): void {
		$vtt = Subtitles::toWebVtt("1\n00:00:01,000 --> 00:00:02,000\nCaf\xE9\n", 'srt');
		$this->assertStringContainsString('Café', $vtt);
	}

	public function testLeavesWebVttAlone(): void {
		$vtt = "WEBVTT\n\n00:00:01.000 --> 00:00:02.000\nHi, there\n";
		$this->assertSame($vtt, Subtitles::toWebVtt($vtt, 'vtt'));
	}
}
