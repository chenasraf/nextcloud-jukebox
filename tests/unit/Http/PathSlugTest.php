<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Http;

use OCA\Jukebox\Http\PathSlug;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PathSlugTest extends TestCase {
	/**
	 * @return array<string, array{string, string|false}>
	 */
	public static function slugs(): array {
		return [
			// URL-safe base64 of "???" is "Pz8_"; standard base64 is "Pz8/"
			'url-safe with underscore' => ['Pz8_', '???'],
			'url-safe with dash' => ['fn5-ID4gQmrDtnJr', '~~~ > Björk'],
			'decodes to invalid UTF-8' => ['-_8', false],
			'unpadded' => ['QmrDtnJr', 'Björk'],
			'standard alphabet still decodes' => ['U2lndXIgUsOzcw==', 'Sigur Rós'],
			'standard alphabet without padding' => ['U2lndXIgUsOzcw', 'Sigur Rós'],
			'not base64' => ['@@@', false],
		];
	}

	#[DataProvider('slugs')]
	public function testDecode(string $slug, string|false $expected): void {
		$this->assertSame($expected, PathSlug::decode($slug));
	}

	public function testRoundTripsNamesThatProduceSlashesInStandardBase64(): void {
		foreach (['???', 'Who Are You?', 'AC/DC', 'Mötley Crüe', '>>>'] as $name) {
			$slug = rtrim(strtr(base64_encode($name), '+/', '-_'), '=');
			$this->assertStringNotContainsString('/', $slug);
			$this->assertSame($name, PathSlug::decode($slug));
		}
	}

	public function testEncodeMatchesTheFrontendAndRoundTrips(): void {
		// hashedPath('Eminem') in src/utils/routing.ts
		$this->assertSame('RW1pbmVt', PathSlug::encode('Eminem'));
		foreach (['Eminem', 'AC/DC', 'Björk', '?>>?'] as $name) {
			$slug = PathSlug::encode($name);
			$this->assertStringNotContainsString('=', $slug);
			$this->assertSame($name, PathSlug::decode($slug));
		}
	}
}
