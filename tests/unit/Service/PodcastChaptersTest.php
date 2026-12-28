<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\PodcastChapters;
use PHPUnit\Framework\TestCase;

class PodcastChaptersTest extends TestCase {
	public function testNormalizesChaptersFileEntries(): void {
		$chapters = PodcastChapters::normalize([
			['startTime' => 90.5, 'title' => ' Second ', 'img' => 'https://cdn.example/2.jpg', 'url' => 'javascript:alert(1)'],
			['startTime' => 0, 'title' => 'Intro'],
			['title' => 'No start'],
			'not a chapter',
		], 'startTime', 'img');

		$this->assertSame([
			['start' => 0.0, 'title' => 'Intro', 'image' => null, 'url' => null],
			['start' => 90.5, 'title' => 'Second', 'image' => 'https://cdn.example/2.jpg', 'url' => null],
		], $chapters);
	}

	public function testReadsSimpleChapters(): void {
		$chapters = PodcastChapters::fromSimpleChapters([
			['start' => '00:01:02.500', 'title' => 'Topic', 'href' => 'https://example.com'],
			['start' => '00:00:00', 'title' => 'Hello'],
			['start' => '1:00:00', 'title' => 'An hour in'],
			['start' => 'soon', 'title' => 'Bad time'],
		]);

		$this->assertSame(
			[[0.0, 'Hello'], [62.5, 'Topic'], [3600.0, 'An hour in']],
			array_map(fn (array $c) => [$c['start'], $c['title']], $chapters),
		);
		$this->assertSame('https://example.com', $chapters[1]['url']);
	}
}
