<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\Db\Playlist;
use OCA\Jukebox\Db\PlaylistItem;
use OCA\Jukebox\Db\PlaylistItemMapper;
use OCA\Jukebox\Db\PlaylistMapper;
use OCA\Jukebox\Db\PlaylistShareMapper;
use OCA\Jukebox\ResponseDefinitions;
use OCA\Jukebox\Service\GpodderSyncService;
use OCA\Jukebox\Service\M3u;
use OCA\Jukebox\Service\PlaylistAccess;
use OCA\Jukebox\Service\PlaylistService;
use OCA\Jukebox\Service\PodcastDownloader;
use OCA\Jukebox\Service\SmartPlaylistRules;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCSController;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;

/**
 * @psalm-api The router calls the actions
 * @psalm-import-type JukeboxPlaylistSummary from ResponseDefinitions
 * @psalm-import-type SmartRules from SmartPlaylistRules
 */
class PlaylistController extends OCSController {
	private const MAX_NAME = 255;
	private const MAX_ITEMS_PER_ADD = 500;
	/** Items read for a playlist's covers: tracks of one album share a picture, so four take more */
	private const COVER_ITEMS = 24;
	/** Thousands of lines fit; anything bigger isn't a playlist */
	private const MAX_M3U_BYTES = 2 * 1024 * 1024;

	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private PlaylistMapper $playlists,
		private PlaylistItemMapper $items,
		private PlaylistService $service,
		private IDBConnection $db,
		private PlaylistAccess $access,
		private PlaylistShareMapper $shares,
		private IURLGenerator $urlGenerator,
		private GpodderSyncService $gpodderSync,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Your playlists, and the playlists others shared with you
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{playlists: list<JukeboxPlaylistSummary>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED, array{error: string}, array{}>
	 *
	 * 200: Your playlists by name, then the shared ones by name, with how many items each has
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/playlists')]
	public function index(): JSONResponse {
		$userId = $this->userId();
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		$playlists = [...$this->playlists->findAllFor($userId), ...$this->access->sharedWith($userId)];
		$counts = $this->items->countFor(array_map(fn (Playlist $p) => $p->getId(), $playlists));
		return new JSONResponse([
			'playlists' => array_map(fn (Playlist $p) => $this->summary($p, $counts[$p->getId()] ?? 0, $userId), $playlists),
		]);
	}

	/**
	 * Make a playlist
	 *
	 * @param string $name What to call it
	 * @param list<array{type: string, id: string|int}> $items Things to put in it right away
	 * @param array<string, mixed>|null $rules Make it a smart playlist that fills itself: type (track, podcast, video), genre, artist, yearFrom, yearTo, addedWithinDays, unplayedOnly, sort (newest, title, random), limit
	 * @return JSONResponse<Http::STATUS_CREATED, array{playlist: JukeboxPlaylistSummary}, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED, array{error: string}, array{}>
	 *
	 * 201: Made
	 * 400: No name
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/playlists')]
	public function create(string $name, array $items = [], ?array $rules = null): JSONResponse {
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
		if ($rules !== null) {
			$playlist->setRules((string)json_encode(SmartPlaylistRules::clean($rules)));
		}
		$this->playlists->insert($playlist);
		$added = $rules === null ? $this->addAll($userId, $playlist, $items) : count($this->service->evaluate($userId, $this->rulesOf($playlist) ?? SmartPlaylistRules::clean([])));
		return new JSONResponse(['playlist' => $this->summary($playlist, $added)], Http::STATUS_CREATED);
	}

	/**
	 * Make a playlist from an M3U or M3U8 file, matching its lines to your library
	 *
	 * @param string $m3u The file's contents
	 * @param string $name What to call the playlist
	 * @return JSONResponse<Http::STATUS_CREATED, array{playlist: JukeboxPlaylistSummary, matched: int, total: int, unmatched: list<string>}, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED, array{error: string}, array{}>
	 *
	 * 201: Made; `unmatched` lists up to 20 lines nothing in your library matched
	 * 400: No name, the file is too large, or it lists nothing
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/playlists/import')]
	public function import(string $m3u, string $name): JSONResponse {
		$userId = $this->userId();
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		$name = self::cleanName($name);
		if ($name === '') {
			return new JSONResponse(['error' => 'A playlist needs a name'], Http::STATUS_BAD_REQUEST);
		}
		if (strlen($m3u) > self::MAX_M3U_BYTES) {
			return new JSONResponse(['error' => 'The file is too large'], Http::STATUS_BAD_REQUEST);
		}
		$entries = M3u::parse($m3u);
		if ($entries === []) {
			return new JSONResponse(['error' => 'The file lists nothing'], Http::STATUS_BAD_REQUEST);
		}

		$matcher = $this->service->m3uMatcher($userId);
		$items = [];
		$unmatched = [];
		foreach ($entries as $entry) {
			$hit = $matcher->match($entry);
			if ($hit !== null) {
				$items[] = $hit;
			} elseif (count($unmatched) < 20) {
				$unmatched[] = $entry['title'] ?? $entry['location'];
			}
		}

		$playlist = new Playlist();
		$playlist->setUserId($userId);
		$playlist->setName($name);
		$playlist->setCreated(time());
		$playlist->setUpdated(time());
		$this->playlists->insert($playlist);
		$added = $this->addAll($userId, $playlist, $items);
		return new JSONResponse([
			'playlist' => $this->summary($playlist, $added),
			'matched' => $added,
			'total' => count($entries),
			'unmatched' => $unmatched,
		], Http::STATUS_CREATED);
	}

	/**
	 * Download a playlist as an M3U8 file, for other players
	 *
	 * @param int $id Playlist ID
	 * @return DataDownloadResponse<Http::STATUS_OK, 'audio/x-mpegurl', array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: The playlist; files are listed by their path in your files, episodes and stations by their web address
	 * 401: Not signed in
	 * 404: No such playlist
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/playlists/{id}/m3u')]
	public function export(int $id): DataDownloadResponse|JSONResponse {
		$userId = $this->userId();
		if ($userId === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		$playlist = $this->access->readable($userId, $id);
		if ($playlist === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		$file = PodcastDownloader::safeName($playlist->getName(), 'Playlist') . '.m3u8';
		return new DataDownloadResponse($this->service->m3uFor($playlist->getUserId(), $playlist), $file, 'audio/x-mpegurl');
	}

	/**
	 * A playlist and what's in it, yours or shared with you
	 *
	 * In a shared playlist, songs, videos, episodes and stations carry a
	 * streamPath (and songs and videos an albumArt or thumbnail) that plays
	 * them through the share.
	 * @param int $id Playlist ID
	 * @return JSONResponse<Http::STATUS_OK, array{playlist: JukeboxPlaylistSummary, items: list<array{itemId: int, type: string, media: array<string, mixed>}>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: The playlist; items whose media is gone are left out, except stations Radio Browser stopped listing, which come as they were added with `unavailable` set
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
		$playlist = $this->access->readable($userId, $id);
		if ($playlist === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		if ($playlist->getUserId() === $userId) {
			// Episodes played and how far in, as a phone app left them since the last sync
			$this->gpodderSync->importRecentProgress($userId);
		}
		$items = $this->service->itemsOf($playlist->getUserId(), $playlist);
		if ($playlist->getUserId() !== $userId) {
			$items = array_map(fn (array $item) => $this->throughShare($id, $item), $items);
		}
		return new JSONResponse(['playlist' => $this->summary($playlist, count($items), $userId, $items), 'items' => $items]);
	}

	/**
	 * Rename a playlist, describe it, or note where its listener got to
	 *
	 * @param int $id Playlist ID
	 * @param string|null $name A new name
	 * @param string|null $description A new description; empty clears it
	 * @param int|null $lastIndex The item last played, to carry on from
	 * @param array<string, mixed>|null $rules A smart playlist's new rules
	 * @return JSONResponse<Http::STATUS_OK, array{playlist: JukeboxPlaylistSummary}, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: Saved
	 * 400: An empty name
	 * 401: Not signed in
	 * 404: No such playlist
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/playlists/{id}')]
	public function update(int $id, ?string $name = null, ?string $description = null, ?int $lastIndex = null, ?array $rules = null): JSONResponse {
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
		if ($rules !== null && $playlist->getRules() !== null) {
			$playlist->setRules((string)json_encode(SmartPlaylistRules::clean($rules)));
			$playlist->setUpdated(time());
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
		$this->shares->deleteForPlaylist($id);
		$this->playlists->delete($playlist);
		return new JSONResponse(['deleted' => true]);
	}

	/**
	 * Add songs, episodes, videos, YouTube videos or stations to the end of a playlist
	 *
	 * @param int $id Playlist ID
	 * @param list<array{type: string, id: string|int}> $items Each by type (track, podcast, video, youtube, radio, chapter) and id (a station's Radio Browser UUID, a chapter's "bookId:position")
	 * @return JSONResponse<Http::STATUS_OK, array{added: int, playlist: JukeboxPlaylistSummary}, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: Added; things that aren't in your library are skipped, and so are stations Radio Browser doesn't list
	 * 400: It's a smart playlist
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
		if ($playlist->getRules() !== null) {
			return new JSONResponse(['error' => 'A smart playlist fills itself'], Http::STATUS_BAD_REQUEST);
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
			$media = in_array($type, PlaylistItem::TYPES, true) && $mediaId !== '' ? $this->service->find($userId, $type, $mediaId) : null;
			if ($media === null) {
				continue;
			}
			$entry = new PlaylistItem();
			$entry->setPlaylistId($playlist->getId());
			$entry->setPosition($position++);
			$entry->setMediaType($type);
			$entry->setMediaId($mediaId);
			$entry->setAdded(time());
			if ($type === 'radio') {
				// What the playlist shows if the station is ever gone from radio-browser
				$entry->setMediaData(json_encode(array_diff_key($media, array_flip(['id', 'userId', 'favorited', 'groups', 'unavailable'])), JSON_THROW_ON_ERROR));
			}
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
	 * A shared playlist's item, set to play through the share
	 *
	 * @param array{itemId: int, type: string, media: array<string, mixed>} $item
	 * @return array{itemId: int, type: string, media: array<string, mixed>}
	 */
	private function throughShare(int $playlistId, array $item): array {
		$type = $item['type'];
		$mediaId = $type === 'radio' ? (string)($item['media']['remoteUuid'] ?? '') : (string)($item['media']['id'] ?? '');
		$base = '/playlists/' . $playlistId . '/media/' . $type . '/' . rawurlencode($mediaId);
		$item['media']['shared'] = true;
		if (in_array($type, ['track', 'video', 'podcast', 'radio', 'chapter'], true)) {
			$item['media']['streamPath'] = $base . '/stream';
		}
		if ($type === 'track' && ($item['media']['albumArt'] ?? null) !== null) {
			$item['media']['albumArt'] = $this->urlGenerator->linkToOCSRouteAbsolute('jukebox.playlistShare.art', ['id' => $playlistId, 'type' => $type, 'mediaId' => $mediaId]);
		}
		if ($type === 'video') {
			$item['media']['thumbnail'] = $this->urlGenerator->linkToOCSRouteAbsolute('jukebox.playlistShare.art', ['id' => $playlistId, 'type' => $type, 'mediaId' => $mediaId]);
		}
		// The owner's covers are only theirs to fetch: these come through the share
		if ($type === 'podcast' && ($item['media']['image'] ?? null) !== null) {
			$item['media']['image'] = $this->urlGenerator->linkToOCSRouteAbsolute('jukebox.playlistShare.art', ['id' => $playlistId, 'type' => $type, 'mediaId' => $mediaId]);
		}
		if ($type === 'chapter' && ($item['media']['cover'] ?? null) !== null) {
			$item['media']['cover'] = $this->urlGenerator->linkToOCSRouteAbsolute('jukebox.playlistShare.art', ['id' => $playlistId, 'type' => $type, 'mediaId' => $mediaId]);
		}
		return $item;
	}

	/**
	 * @param list<array{itemId: int, type: string, media: array<string, mixed>}>|null $resolved
	 *                                                                                           The playlist's items as the viewer gets them, when already at hand
	 * @return JukeboxPlaylistSummary
	 */
	private function summary(Playlist $playlist, int $items, ?string $viewer = null, ?array $resolved = null): array {
		$shared = $viewer !== null && $playlist->getUserId() !== $viewer;
		return [
			'covers' => PlaylistService::coversIn($resolved ?? $this->firstItems($playlist, $shared)),
			'id' => $playlist->getId(),
			'name' => $playlist->getName(),
			'description' => $playlist->getDescription(),
			'items' => $items,
			'updated' => $playlist->getUpdated(),
			'lastIndex' => $playlist->getLastIndex(),
			'rules' => $this->rulesOf($playlist),
			'shared' => $shared,
			'ownerName' => $shared ? $this->access->ownerName($playlist) : null,
		];
	}

	/**
	 * The playlist's first items, enough to find four covers among, as the
	 * viewer gets them
	 *
	 * @return list<array{itemId: int, type: string, media: array<string, mixed>}>
	 */
	private function firstItems(Playlist $playlist, bool $shared): array {
		$owner = $playlist->getUserId();
		$rules = $this->rulesOf($playlist);
		$items = $rules !== null
			? array_slice($this->service->evaluate($owner, $rules), 0, self::COVER_ITEMS)
			: $this->service->resolve($owner, $this->items->findFirstForPlaylist($playlist->getId(), self::COVER_ITEMS));
		if ($shared) {
			$items = array_map(fn (array $item) => $this->throughShare($playlist->getId(), $item), $items);
		}
		return $items;
	}

	/**
	 * @return SmartRules|null Null for a playlist of chosen items
	 */
	private function rulesOf(Playlist $playlist): ?array {
		return $this->service->rulesOf($playlist);
	}

	private static function cleanName(string $name): string {
		return trim(mb_substr((string)preg_replace('/\s+/u', ' ', $name), 0, self::MAX_NAME));
	}

	private function userId(): ?string {
		return $this->userSession->getUser()?->getUID();
	}
}
