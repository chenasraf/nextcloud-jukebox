<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\PlaylistService;
use PHPUnit\Framework\TestCase;

class PlaylistCoversTest extends TestCase {
	/**
	 * @param array<string, mixed> $media
	 * @return array{itemId: int, type: string, media: array<string, mixed>}
	 */
	private static function item(string $type, array $media): array {
		static $id = 0;
		return ['itemId' => ++$id, 'type' => $type, 'media' => $media];
	}

	public function testFourDifferentCoversInOrder(): void {
		$covers = PlaylistService::coversIn([
			self::item('track', ['albumArt' => 'a']),
			self::item('track', ['albumArt' => 'a']),
			self::item('video', ['thumbnail' => 'v']),
			self::item('podcast', ['image' => 'p']),
			self::item('radio', ['favicon' => 'r']),
			self::item('chapter', ['cover' => 'c']),
		]);

		$this->assertSame(['a', 'v', 'p', 'r'], $covers);
	}

	public function testItemsWithoutAPictureAreSkipped(): void {
		$covers = PlaylistService::coversIn([
			self::item('track', ['albumArt' => null]),
			self::item('radio', ['favicon' => '']),
			self::item('chapter', ['cover' => 'c']),
		]);

		$this->assertSame(['c'], $covers);
	}

	public function testAnItemsFirstPictureFieldWins(): void {
		$this->assertSame(['art'], PlaylistService::coversIn([self::item('track', ['albumArt' => 'art', 'image' => 'other'])]));
	}

	public function testAnEmptyPlaylistHasNoCovers(): void {
		$this->assertSame([], PlaylistService::coversIn([]));
	}
}
