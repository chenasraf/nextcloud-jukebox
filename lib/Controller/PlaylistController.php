<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\Db\Playlist;
use OCA\Jukebox\Db\PlaylistItem;
use OCA\Jukebox\Db\PlaylistItemMapper;
use OCA\Jukebox\Db\PlaylistMapper;
use OCA\Jukebox\ResponseDefinitions;
use OCA\Jukebox\Service\PlaylistService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCSController;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * @psalm-api The router calls the actions
 * @psalm-import-type JukeboxPlaylistSummary from ResponseDefinitions
 */
class PlaylistController extends OCSController {
	private const MAX_NAME = 255;
	private const MAX_ITEMS_PER_ADD = 500;

	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private PlaylistMapper $playlists,
		private PlaylistItemMapper $items,
		private PlaylistService $service,
		private IDBConnection $db,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Your playlists
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{playlists: list<JukeboxPlaylistSummary>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED, array{error: string}, array{}>
	 *
	 * 200: Playlists by name, with how many items each has
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/playlists')]
	public function index(): JSONResponse {
		$userId = $this->userId();
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		$playlists = $this->playlists->findAllFor($userId);
		$counts = $this->items->countFor(array_map(fn (Playlist $p) => $p->getId(), $playlists));
		return new JSONResponse([
			'playlists' => array_map(fn (Playlist $p) => $this->summary($p, $counts[$p->getId()] ?? 0), $playlists),
		]);
	}

	/**
	 * Make a playlist
	 *
	 * @param string $name What to call it
	 * @param list<array{type: string, id: string|int}> $items Things to put in it right away
	 * @return JSONResponse<Http::STATUS_CREATED, array{playlist: JukeboxPlaylistSummary}, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED, array{error: string}, array{}>
	 *
	 * 201: Made
	 * 400: No name
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/playlists')]
	public function create(string $name, array $items = []): JSONResponse {
		$userId = $this->userId();
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		$name = self::cleanName($name);
		if ($name === '') {
			return new JSONResponse(['error' => 'A playlist needs a name'], Http::STATUS_BAD_REQUEST);
		}
		$playlist = new Playlist();
		$playlist->setUserId($userId);
		$playlist->setName($name);
		$playlist->setCreated(time());
		$playlist->setUpdated(time());
		$this->playlists->insert($playlist);
		$added = $this->addAll($userId, $playlist, $items);
		return new JSONResponse(['playlist' => $this->summary($playlist, $added)], Http::STATUS_CREATED);
	}

	/**
	 * A playlist and what's in it
	 *
	 * @param int $id Playlist ID
	 * @return JSONResponse<Http::STATUS_OK, array{playlist: JukeboxPlaylistSummary, items: list<array{itemId: int, type: string, media: array<string, mixed>}>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: The playlist; items whose media is gone are left out
	 * 401: Not signed in
	 * 404: No such playlist
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/playlists/{id}')]
	public function show(int $id): JSONResponse {
		$userId = $this->userId();
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		$playlist = $this->playlists->findOne($userId, $id);
		if ($playlist === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		$items = $this->service->resolve($userId, $this->items->findForPlaylist($id));
		return new JSONResponse(['playlist' => $this->summary($playlist, count($items)), 'items' => $items]);
	}

	/**
	 * Rename a playlist, describe it, or note where its listener got to
	 *
	 * @param int $id Playlist ID
	 * @param string|null $name A new name
	 * @param string|null $description A new description; empty clears it
	 * @param int|null $lastIndex The item last played, to carry on from
	 * @return JSONResponse<Http::STATUS_OK, array{playlist: JukeboxPlaylistSummary}, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: Saved
	 * 400: An empty name
	 * 401: Not signed in
	 * 404: No such playlist
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/playlists/{id}')]
	public function update(int $id, ?string $name = null, ?string $description = null, ?int $lastIndex = null): JSONResponse {
		$userId = $this->userId();
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		$playlist = $this->playlists->findOne($userId, $id);
		if ($playlist === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		if ($name !== null) {
			$name = self::cleanName($name);
			if ($name === '') {
				return new JSONResponse(['error' => 'A playlist needs a name'], Http::STATUS_BAD_REQUEST);
			}
			$playlist->setName($name);
			$playlist->setUpdated(time());
		}
		if ($description !== null) {
			$description = trim(mb_substr($description, 0, 2000));
			$playlist->setDescription($description === '' ? null : $description);
			$playlist->setUpdated(time());
		}
		if ($lastIndex !== null) {
			$playlist->setLastIndex(max(0, $lastIndex));
		}
		$this->playlists->update($playlist);
		return new JSONResponse(['playlist' => $this->summary($playlist, $this->items->countFor([$id])[$id] ?? 0)]);
	}

	/**
	 * Delete a playlist; what was in it stays in your library
	 *
	 * @param int $id Playlist ID
	 * @return JSONResponse<Http::STATUS_OK, array{deleted: bool}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: Deleted
	 * 401: Not signed in
	 * 404: No such playlist
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/playlists/{id}')]
	public function destroy(int $id): JSONResponse {
		$userId = $this->userId();
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		$playlist = $this->playlists->findOne($userId, $id);
		if ($playlist === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		$this->items->deleteForPlaylist($id);
		$this->playlists->delete($playlist);
		return new JSONResponse(['deleted' => true]);
	}

	/**
	 * Add songs, episodes, videos or stations to the end of a playlist
	 *
	 * @param int $id Playlist ID
	 * @param list<array{type: string, id: string|int}> $items Each by type (track, podcast, video, radio) and id (a station's Radio Browser UUID)
	 * @return JSONResponse<Http::STATUS_OK, array{added: int, playlist: JukeboxPlaylistSummary}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: Added; things that aren't in your library are skipped
	 * 401: Not signed in
	 * 404: No such playlist
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/playlists/{id}/items')]
	public function addItems(int $id, array $items): JSONResponse {
		$userId = $this->userId();
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		$playlist = $this->playlists->findOne($userId, $id);
		if ($playlist === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		$added = $this->addAll($userId, $playlist, $items);
		return new JSONResponse([
			'added' => $added,
			'playlist' => $this->summary($playlist, $this->items->countFor([$id])[$id] ?? 0),
		]);
	}

	/**
	 * Take an item out of a playlist
	 *
	 * @param int $id Playlist ID
	 * @param int $itemId The item's ID within the playlist
	 * @return JSONResponse<Http::STATUS_OK, array{removed: bool}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: Removed
	 * 401: Not signed in
	 * 404: No such playlist or item
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/playlists/{id}/items/{itemId}')]
	public function removeItem(int $id, int $itemId): JSONResponse {
		$userId = $this->userId();
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		$playlist = $this->playlists->findOne($userId, $id);
		$item = null;
		foreach ($playlist === null ? [] : $this->items->findForPlaylist($id) as $candidate) {
			if ($candidate->getId() === $itemId) {
				$item = $candidate;
			}
		}
		if ($playlist === null || $item === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		$this->items->delete($item);
		$playlist->setUpdated(time());
		$this->playlists->update($playlist);
		return new JSONResponse(['removed' => true]);
	}

	/**
	 * Put a playlist's items in a new order
	 *
	 * @param int $id Playlist ID
	 * @param list<int> $itemIds Every item's ID, in the new order
	 * @return JSONResponse<Http::STATUS_OK, array{ordered: bool}, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: Reordered
	 * 400: The list isn't exactly the playlist's items
	 * 401: Not signed in
	 * 404: No such playlist
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/playlists/{id}/order')]
	public function reorder(int $id, array $itemIds): JSONResponse {
		$userId = $this->userId();
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		$playlist = $this->playlists->findOne($userId, $id);
		if ($playlist === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		$byId = [];
		foreach ($this->items->findForPlaylist($id) as $item) {
			$byId[$item->getId()] = $item;
		}
		$order = array_map('intval', $itemIds);
		$given = $order;
		sort($given);
		$existing = array_keys($byId);
		sort($existing);
		if ($given !== $existing) {
			return new JSONResponse(['error' => 'Give every item once'], Http::STATUS_BAD_REQUEST);
		}
		$this->db->beginTransaction();
		try {
			foreach ($order as $position => $itemId) {
				$item = $byId[$itemId];
				if ($item->getPosition() !== $position) {
					$item->setPosition($position);
					$this->items->update($item);
				}
			}
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
		$playlist->setUpdated(time());
		$this->playlists->update($playlist);
		return new JSONResponse(['ordered' => true]);
	}

	/**
	 * @param array<array-key, mixed> $items
	 * @return int How many were added
	 */
	private function addAll(string $userId, Playlist $playlist, array $items): int {
		$position = $this->items->nextPosition($playlist->getId());
		$added = 0;
		foreach (array_slice($items, 0, self::MAX_ITEMS_PER_ADD) as $item) {
			if (!is_array($item)) {
				continue;
			}
			$type = is_string($item['type'] ?? null) ? $item['type'] : '';
			$mediaId = is_scalar($item['id'] ?? null) ? (string)$item['id'] : '';
			if (!in_array($type, PlaylistItem::TYPES, true) || $mediaId === '' || !$this->service->exists($userId, $type, $mediaId)) {
				continue;
			}
			$entry = new PlaylistItem();
			$entry->setPlaylistId($playlist->getId());
			$entry->setPosition($position++);
			$entry->setMediaType($type);
			$entry->setMediaId($mediaId);
			$entry->setAdded(time());
			$this->items->insert($entry);
			$added++;
		}
		if ($added > 0) {
			$playlist->setUpdated(time());
			$this->playlists->update($playlist);
		}
		return $added;
	}

	/**
	 * @return JukeboxPlaylistSummary
	 */
	private function summary(Playlist $playlist, int $items): array {
		return [
			'id' => $playlist->getId(),
			'name' => $playlist->getName(),
			'description' => $playlist->getDescription(),
			'items' => $items,
			'updated' => $playlist->getUpdated(),
			'lastIndex' => $playlist->getLastIndex(),
		];
	}

	private static function cleanName(string $name): string {
		return trim(mb_substr((string)preg_replace('/\s+/u', ' ', $name), 0, self::MAX_NAME));
	}

	private function userId(): ?string {
		return $this->userSession->getUser()?->getUID();
	}
}
