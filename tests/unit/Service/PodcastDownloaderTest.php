<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\PodcastDownloader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PodcastDownloaderTest extends TestCase {
	/** @return array<string, array{string, string}> */
	public static function names(): array {
		return [
			'plain' => ['Episode 12', 'Episode 12'],
			'slashes and colons' => ['AC/DC: Live\\Loud', 'AC-DC- Live-Loud'],
			'reserved characters' => ['What? <Really> "yes" | no*', 'What- -Really- -yes- - no'],
			'leading dots' => ['..hidden', 'hidden'],
			'whitespace runs' => ["Tabs\tand  spaces\n", 'Tabs and spaces'],
			'empty' => ['  ..  ', 'Fallback'],
		];
	}

	#[DataProvider('names')]
	public function testSafeName(string $name, string $expected): void {
		$this->assertSame($expected, PodcastDownloader::safeName($name, 'Fallback'));
	}

	public function testLongNamesAreCut(): void {
		$name = PodcastDownloader::safeName(str_repeat('é', 300), 'Fallback');
		$this->assertSame(120, mb_strlen($name));
	}
}
