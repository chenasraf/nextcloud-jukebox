<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\SmartPlaylistRules;
use PHPUnit\Framework\TestCase;

class SmartPlaylistRulesTest extends TestCase {
	public function testDefaults(): void {
		$this->assertSame([
			'type' => 'track', 'genre' => null, 'artist' => null, 'yearFrom' => null, 'yearTo' => null,
			'addedWithinDays' => null, 'unplayedOnly' => false, 'sort' => 'newest', 'limit' => 100,
		], SmartPlaylistRules::clean([]));
	}

	public function testCleansValues(): void {
		$rules = SmartPlaylistRules::clean([
			'type' => 'track', 'genre' => '  Rock ', 'artist' => '', 'yearFrom' => '2010', 'yearTo' => 1990,
			'addedWithinDays' => -3, 'sort' => 'loudest', 'limit' => 100000, 'unplayedOnly' => true,
		]);
		$this->assertSame('Rock', $rules['genre']);
		$this->assertNull($rules['artist']);
		$this->assertSame([1990, 2010], [$rules['yearFrom'], $rules['yearTo']], 'a backwards range is turned around');
		$this->assertNull($rules['addedWithinDays']);
		$this->assertSame('newest', $rules['sort']);
		$this->assertSame(SmartPlaylistRules::MAX_LIMIT, $rules['limit']);
		$this->assertFalse($rules['unplayedOnly'], 'only episodes can be unplayed');
	}

	public function testDropsRulesThatDontApplyToTheType(): void {
		$rules = SmartPlaylistRules::clean(['type' => 'podcast', 'artist' => 'Someone', 'yearFrom' => 2000, 'unplayedOnly' => true]);
		$this->assertNull($rules['artist']);
		$this->assertNull($rules['yearFrom']);
		$this->assertTrue($rules['unplayedOnly']);
	}
}
