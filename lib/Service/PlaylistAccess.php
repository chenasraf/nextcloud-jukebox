<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\AppInfo\Application;
use OCA\Jukebox\Db\Playlist;
use OCA\Jukebox\Db\PlaylistMapper;
use OCA\Jukebox\Db\PlaylistShareMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Who may see a playlist: its owner, and the users it's shared with, directly
 * or through a group they're in now. Only the owner may change it.
 */
class PlaylistAccess {
	public function __construct(
		private PlaylistMapper $playlists,
		private PlaylistShareMapper $shares,
		private PlaylistService $service,
		private IGroupManager $groupManager,
		private IUserManager $userManager,
		private IDBConnection $db,
	) {
	}

	/**
	 * The playlist, when the user owns it or it's shared with them
	 */
	public function readable(string $userId, int $playlistId): ?Playlist {
		$playlist = $this->playlists->findById($playlistId);
		if ($playlist === null) {
			return null;
		}
		if ($playlist->getUserId() === $userId) {
			return $playlist;
		}
		return in_array($playlistId, $this->sharedIds($userId), true) ? $playlist : null;
	}

	/**
	 * Other people's playlists shared with the user
	 *
	 * @return list<Playlist> By name
	 */
	public function sharedWith(string $userId): array {
		$found = array_filter(
			$this->playlists->findByIds($this->sharedIds($userId)),
			fn (Playlist $p) => $p->getUserId() !== $userId,
		);
		usort($found, fn (Playlist $a, Playlist $b) => strcasecmp($a->getName(), $b->getName()));
		return array_values($found);
	}

	/**
	 * Whether the playlist holds this media now, so only what's in it can be
	 * played through it
	 */
	public function holds(Playlist $playlist, string $type, string $mediaId): bool {
		if ($playlist->getRules() !== null) {
			foreach ($this->service->itemsOf($playlist->getUserId(), $playlist) as $item) {
				if ($item['type'] === $type && (string)$item['media']['id'] === $mediaId) {
					return true;
				}
			}
			return false;
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from(Application::tableName('playlist_items'))
			->where($qb->expr()->eq('playlist_id', $qb->createNamedParameter($playlist->getId(), IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('media_type', $qb->createNamedParameter($type)))
			->andWhere($qb->expr()->eq('media_id', $qb->createNamedParameter($mediaId)))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$found = $result->fetchOne() !== false;
		$result->closeCursor();
		return $found;
	}

	public function ownerName(Playlist $playlist): string {
		return $this->userManager->getDisplayName($playlist->getUserId()) ?? $playlist->getUserId();
	}

	/**
	 * @return list<int>
	 */
	private function sharedIds(string $userId): array {
		$user = $this->userManager->get($userId);
		$groups = $user === null ? [] : array_values(array_map('strval', $this->groupManager->getUserGroupIds($user)));
		return $this->shares->playlistIdsFor($userId, $groups);
	}
}
