<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Controller;

use OCA\Jukebox\Controller\RadioController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RadioCountryTest extends TestCase {
	/**
	 * @return array<string, array{string, ?string}>
	 */
	public static function locales(): array {
		return [
			'language and country' => ['de_DE', 'DE'],
			'another country' => ['pt_BR', 'BR'],
			'with a script' => ['zh_Hans_CN', 'CN'],
			'language only' => ['de', null],
			'English with no country' => ['en', null],
			'empty' => ['', null],
		];
	}

	#[DataProvider('locales')]
	public function testCountryComesFromTheLocale(string $locale, ?string $country): void {
		$this->assertSame($country, RadioController::countryOf($locale));
	}
}
