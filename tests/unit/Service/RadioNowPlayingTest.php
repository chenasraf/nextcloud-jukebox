<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\RadioNowPlaying;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RadioNowPlayingTest extends TestCase {
	/** @return array<string, array{string, ?string}> */
	public static function blocks(): array {
		return [
			'title and url' => ["StreamTitle='Daft Punk - One More Time';StreamUrl='https://example.com';\0\0\0", 'Daft Punk - One More Time'],
			'title only' => ["StreamTitle='Some Song';\0\0", 'Some Song'],
			'apostrophe in the title' => ["StreamTitle='Guns N' Roses - Don't Cry';StreamUrl='';", "Guns N' Roses - Don't Cry"],
			'empty between songs' => ["StreamTitle='';\0", null],
			'only a dash' => ["StreamTitle=' - ';", null],
			'latin-1' => ["StreamTitle='Beyonc\xE9 - Halo';", 'Beyoncé - Halo'],
			'no title' => ["StreamUrl='https://example.com';", null],
		];
	}

	#[DataProvider('blocks')]
	public function testParse(string $block, ?string $expected): void {
		$this->assertSame($expected, RadioNowPlaying::parse($block));
	}
}
