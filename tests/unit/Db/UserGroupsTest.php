<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Tests\Unit\Db;

use OCA\Jukebox\Db\PodcastSubscription;
use OCA\Jukebox\Db\RadioStation;
use PHPUnit\Framework\TestCase;

final class UserGroupsTest extends TestCase {
	public function testCleansNames(): void {
		$sub = new PodcastSubscription();
		$sub->setGroups(['  Morning  ', 'tech', 'Tech', "Long\t drive", '', '   ', 3, null]);

		$this->assertSame(['Morning', 'tech', 'Long drive'], $sub->getGroups());
	}

	public function testLimitsCountAndLength(): void {
		$sub = new PodcastSubscription();
		$sub->setGroups([str_repeat('x', 60), ...array_map(fn (int $i) => "g$i", range(1, 30))]);

		$groups = $sub->getGroups();
		$this->assertCount(20, $groups);
		$this->assertSame(40, mb_strlen($groups[0]));
	}

	public function testEmptyListClearsTheField(): void {
		$station = new RadioStation();
		$station->setGroups(['Jazz']);
		$station->setGroups([]);

		$this->assertNull($station->getUserGroups());
		$this->assertSame([], $station->getGroups());
	}

	public function testUnreadableJsonReadsAsNoGroups(): void {
		$sub = new PodcastSubscription();
		$sub->setUserGroups('{not json');

		$this->assertSame([], $sub->getGroups());
	}
}
