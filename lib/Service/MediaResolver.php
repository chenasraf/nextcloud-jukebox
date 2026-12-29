<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\Db\BookChapterMapper;
use OCA\Jukebox\Db\BookMapper;
use OCA\Jukebox\Db\PlaylistItem;
use OCA\Jukebox\Db\PlaylistMapper;
use OCA\Jukebox\Db\Track;
use OCA\Jukebox\Db\TrackMapper;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Turns things a listener picked into what plays: songs, episodes, videos,
 * stations and chapters as they are, and albums, artists, genres, audiobooks
 * and playlists as what they hold, all in order.
 */
class MediaResolver {
	/** A pick this large is a mistake, not a queue */
	public const MAX_ITEMS = 5000;
	/** Kinds that are played as they are, as a playlist names them */
	private const PLAYABLE = ['track', 'podcast', 'video', 'youtube', 'radio', 'chapter'];

	public function __construct(
		private PlaylistService $playlists,
		private TrackMapper $tracks,
		private BookMapper $books,
		private BookChapterMapper $chapters,
		private PlaylistMapper $playlistMapper,
	) {
	}

	/**
	 * @param list<array{type: string, id: string}> $picks In the order they show
	 * @return list<array{type: string, media: array<string, mixed>}> What they hold, in order;
	 *                                                                anything gone or unknown is left out
	 */
	public function resolve(string $userId, array $picks): array {
		$items = [];
		foreach ($picks as $pick) {
			foreach ($this->expand($userId, $pick['type'], $pick['id']) as $item) {
				$items[] = $item;
				if (count($items) >= self::MAX_ITEMS) {
					break 2;
				}
			}
		}

		$resolved = [];
		foreach ($this->playlists->resolve($userId, array_map(function (array $item): PlaylistItem {
			$entity = new PlaylistItem();
			$entity->setMediaType($item['type']);
			$entity->setMediaId($item['id']);
			return $entity;
		}, $items)) as $entry) {
			$resolved[] = ['type' => $entry['type'], 'media' => $entry['media']];
		}
		return $resolved;
	}

	/**
	 * @return list<array{type: string, id: string}>
	 */
	private function expand(string $userId, string $type, string $id): array {
		if ($type === 'episode') {
			$type = 'podcast';
		}
		if (in_array($type, self::PLAYABLE, true)) {
			return [['type' => $type, 'id' => $id]];
		}
		return match ($type) {
			'album' => $this->trackIds($this->albumTracks($userId, $id)),
			'artist' => $this->trackIds($this->artistTracks($userId, $id)),
			'genre' => $this->trackIds($this->tracks->findByGenre($userId, $id)),
			'audiobook' => $this->bookChapters($userId, (int)$id),
			'playlist' => $this->playlistItems($userId, (int)$id),
			default => [],
		};
	}

	/**
	 * An album named "albumArtist|album", in disc and track order
	 *
	 * @return array<Track>
	 */
	private function albumTracks(string $userId, string $id): array {
		$split = strpos($id, '|');
		if ($split === false) {
			return [];
		}
		return $this->tracks->findByAlbum($userId, substr($id, 0, $split), substr($id, $split + 1));
	}

	/**
	 * An artist's songs, album by album, each in its own order
	 *
	 * @return array<Track>
	 */
	private function artistTracks(string $userId, string $artist): array {
		$tracks = $this->tracks->findByArtist($userId, $artist);
		usort($tracks, fn (Track $a, Track $b) => strnatcasecmp((string)$a->getAlbum(), (string)$b->getAlbum())
			?: Track::compareInAlbum($a, $b));
		return $tracks;
	}

	/**
	 * @param array<Track> $tracks
	 * @return list<array{type: string, id: string}>
	 */
	private function trackIds(array $tracks): array {
		return array_values(array_map(fn (Track $t) => ['type' => 'track', 'id' => (string)$t->getId()], $tracks));
	}

	/**
	 * @return list<array{type: string, id: string}>
	 */
	private function bookChapters(string $userId, int $bookId): array {
		try {
			$book = $this->books->find($userId, $bookId);
		} catch (DoesNotExistException) {
			return [];
		}
		return array_values(array_map(
			fn ($chapter) => ['type' => 'chapter', 'id' => $book->getId() . ':' . $chapter->getPosition()],
			$this->chapters->findByBookId($book->getId()),
		));
	}

	/**
	 * What one of the listener's own playlists holds now
	 *
	 * @return list<array{type: string, id: string}>
	 */
	private function playlistItems(string $userId, int $playlistId): array {
		$playlist = $this->playlistMapper->findOne($userId, $playlistId);
		if ($playlist === null) {
			return [];
		}
		$items = [];
		foreach ($this->playlists->itemsOf($userId, $playlist) as $entry) {
			/** @var mixed $id */
			$id = $entry['type'] === 'radio' ? ($entry['media']['remoteUuid'] ?? null) : ($entry['media']['id'] ?? null);
			if (is_string($id) || is_int($id)) {
				$items[] = ['type' => $entry['type'], 'id' => (string)$id];
			}
		}
		return $items;
	}
}
