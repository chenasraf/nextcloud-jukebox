<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\PodcastFeedParserService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PodcastFeedParserServiceTest extends TestCase {
	/**
	 * @return array<string, array{?string, ?string}>
	 */
	public static function titles(): array {
		return [
			'null stays null' => [null, null],
			'plain text is unchanged' => ['Late Night Linux', 'Late Night Linux'],
			'escaped ampersand' => ['Galaxy Note 10 &amp; Note 10+', 'Galaxy Note 10 & Note 10+'],
			'numeric and named entities' => ['It&#039;s &quot;Real&quot; &hellip;', 'It\'s "Real" …'],
			'markup is dropped' => ['<b>Episode</b> 1', 'Episode 1'],
			'surrounding space is trimmed' => ["  Episode 2\n", 'Episode 2'],
		];
	}

	#[DataProvider('titles')]
	public function testPlainText(?string $input, ?string $expected): void {
		$this->assertSame($expected, PodcastFeedParserService::plainText($input));
	}
}
