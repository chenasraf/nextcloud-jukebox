<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\AppInfo\Application;
use OCA\Jukebox\Db\PlaylistItem;
use OCA\Jukebox\Db\PodcastEpisode;
use OCA\Jukebox\Db\RadioStation;
use OCA\Jukebox\Db\Track;
use OCA\Jukebox\Db\Video;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Turns playlist items into the media they name, the way the player plays them.
 * Items whose media is gone (a deleted file, an unsubscribed podcast's episode
 * that was removed) are left out.
 */
class PlaylistService {
	public function __construct(
		private IDBConnection $db,
	) {
	}

	/**
	 * @param list<PlaylistItem> $items
	 * @return list<array{itemId: int, type: string, media: array<string, mixed>}> In the items' order
	 */
	public function resolve(string $userId, array $items): array {
		$idsByType = [];
		foreach ($items as $item) {
			$idsByType[$item->getMediaType()][] = $item->getMediaId();
		}

		$found = [];
		foreach ($idsByType as $type => $ids) {
			$found[$type] = $this->lookUp($userId, $type, array_values(array_unique($ids)));
		}

		$resolved = [];
		foreach ($items as $item) {
			$media = $found[$item->getMediaType()][$item->getMediaId()] ?? null;
			if ($media !== null) {
				$resolved[] = ['itemId' => $item->getId(), 'type' => $item->getMediaType(), 'media' => $media];
			}
		}
		return $resolved;
	}

	/**
	 * Whether the user has this media, so only real things go in a playlist
	 */
	public function exists(string $userId, string $type, string $id): bool {
		return $this->lookUp($userId, $type, [$id]) !== [];
	}

	/**
	 * @param list<string> $ids
	 * @return array<string, array<string, mixed>> Media JSON by id
	 */
	private function lookUp(string $userId, string $type, array $ids): array {
		/** @var array{0: string, 1: string, 2: class-string<Track|PodcastEpisode|Video|RadioStation>}|null $spec */
		$spec = match ($type) {
			'track' => ['music', 'id', Track::class],
			'podcast' => ['podcast_eps', 'id', PodcastEpisode::class],
			'video' => ['videos', 'id', Video::class],
			'radio' => ['radio_stations', 'remote_uuid', RadioStation::class],
			default => null,
		};
		if ($spec === null || $ids === []) {
			return [];
		}
		[$table, $column, $entity] = $spec;
		$numeric = $column === 'id';
		$found = [];
		foreach (array_chunk($ids, 500) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from(Application::tableName($table))
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->in($column, $numeric
					? $qb->createNamedParameter(array_map('intval', $chunk), IQueryBuilder::PARAM_INT_ARRAY)
					: $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_STR_ARRAY)));
			$result = $qb->executeQuery();
			while (($row = $result->fetch()) !== false) {
				$media = $entity::fromRow($row);
				$key = (string)($numeric ? $row['id'] : $row['remote_uuid']);
				$found[$key] = $this->json($type, $media);
			}
			$result->closeCursor();
		}
		return $found;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function json(string $type, Track|PodcastEpisode|Video|RadioStation $media): array {
		/** @var array<string, mixed> $json */
		$json = $media->jsonSerialize();
		if ($type === 'track' && $media instanceof Track) {
			$json['albumArt'] = $media->getAlbumArtUrl();
		}
		// The full tag dump is never shown
		unset($json['rawData']);
		return $json;
	}
}
