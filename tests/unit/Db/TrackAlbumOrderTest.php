<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Tests\Unit\Db;

use OCA\Jukebox\Db\Track;
use PHPUnit\Framework\TestCase;

final class TrackAlbumOrderTest extends TestCase {
	public function testDiscThenTrackNumberThenTitle(): void {
		$track = function (string $title, ?int $number, ?int $disc = null): Track {
			$t = new Track();
			$t->setTitle($title);
			$t->setTrackNumber($number);
			$t->setDiscNumber($disc);
			return $t;
		};
		$tracks = [
			$track('Untagged B', null),
			$track('Ten', 10),
			$track('Disc two opener', 1, 2),
			$track('Two', 2),
			$track('Untagged A', null),
			$track('One', 1, 1),
		];

		usort($tracks, [Track::class, 'compareInAlbum']);

		$this->assertSame(
			['One', 'Two', 'Ten', 'Untagged A', 'Untagged B', 'Disc two opener'],
			array_map(fn (Track $t) => $t->getTitle(), $tracks),
		);
	}
}
