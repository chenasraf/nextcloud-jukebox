<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Db\BookChapterMapper;
use OCA\Jukebox\Db\BookMapper;
use OCA\Jukebox\Db\PlaylistItem;
use OCA\Jukebox\Db\PlaylistMapper;
use OCA\Jukebox\Db\Track;
use OCA\Jukebox\Db\TrackMapper;
use OCA\Jukebox\Service\MediaResolver;
use OCA\Jukebox\Service\PlaylistService;
use PHPUnit\Framework\TestCase;

final class MediaResolverTest extends TestCase {
	public function testExpandsContainersInPlaceAndKeepsTheOrder(): void {
		$tracks = $this->createMock(TrackMapper::class);
		$tracks->method('findByAlbum')->with('alice', 'Eminem', 'The Death of Slim Shady')
			->willReturn([$this->track(11, 'Album', 1, 1), $this->track(12, 'Album', 1, 2)]);
		$tracks->method('findByArtist')->with('alice', 'Fall Out Boy')
			->willReturn([$this->track(23, 'Zebra', 1, 1), $this->track(21, 'Alpha', 1, 2), $this->track(22, 'Alpha', 1, 1)]);

		$resolved = $this->resolver($tracks)->resolve('alice', [
			['type' => 'video', 'id' => '5'],
			['type' => 'album', 'id' => 'Eminem|The Death of Slim Shady'],
			['type' => 'episode', 'id' => '7'],
			['type' => 'artist', 'id' => 'Fall Out Boy'],
			['type' => 'nonsense', 'id' => '1'],
			['type' => 'album', 'id' => 'no separator'],
		]);

		$this->assertSame(
			['video:5', 'track:11', 'track:12', 'podcast:7', 'track:22', 'track:21', 'track:23'],
			array_map(fn (array $r) => $r['type'] . ':' . $r['media']['id'], $resolved),
		);
	}

	private function resolver(TrackMapper $tracks): MediaResolver {
		$playlists = $this->createMock(PlaylistService::class);
		// Stands in for the lookup: every named item exists
		$playlists->method('resolve')->willReturnCallback(fn (string $user, array $items) => array_map(
			fn (PlaylistItem $i) => ['itemId' => 0, 'type' => $i->getMediaType(), 'media' => ['id' => $i->getMediaId()]],
			$items,
		));
		return new MediaResolver(
			$playlists,
			$tracks,
			$this->createMock(BookMapper::class),
			$this->createMock(BookChapterMapper::class),
			$this->createMock(PlaylistMapper::class),
		);
	}

	private function track(int $id, string $album, int $disc, int $number): Track {
		$track = new Track();
		$track->setId($id);
		$track->setAlbum($album);
		$track->setDiscNumber($disc);
		$track->setTrackNumber($number);
		$track->setTitle('Song ' . $id);
		return $track;
	}
}
