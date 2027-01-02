<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\AppInfo\Application;
use OCA\Jukebox\Db\Book;
use OCA\Jukebox\Db\BookChapterMapper;
use OCA\Jukebox\Db\BookListenedMapper;
use OCA\Jukebox\Db\BookProgressMapper;
use OCA\Jukebox\Db\JukeboxEntityMapper;
use OCA\Jukebox\Db\Playlist;
use OCA\Jukebox\Db\PlaylistItem;
use OCA\Jukebox\Db\PlaylistItemMapper;
use OCA\Jukebox\Db\PodcastEpisode;
use OCA\Jukebox\Db\PodcastEpisodePlayMapper;
use OCA\Jukebox\Db\RadioStation;
use OCA\Jukebox\Db\Track;
use OCA\Jukebox\Db\Video;
use OCA\Jukebox\Db\YouTubeVideo;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IURLGenerator;

/**
 * Turns playlist items into the media they name, the way the player plays them.
 * Items whose media is gone (a deleted file, an unsubscribed podcast's episode
 * that was removed) are left out. A station the owner never saved comes from
 * radio-browser, and once radio-browser stops listing it, it shows as it was
 * when it was added, marked unavailable.
 *
 * @psalm-import-type SmartRules from SmartPlaylistRules
 */
class PlaylistService {
	public function __construct(
		private IDBConnection $db,
		private PodcastEpisodePlayMapper $plays,
		private NextEpisodePicker $picker,
		private PlaylistItemMapper $items,
		private BookChapterMapper $chapters,
		private BookListenedMapper $listened,
		private BookProgressMapper $progress,
		private JukeboxEntityMapper $entities,
		private IURLGenerator $urlGenerator,
		private RadioBrowser $radioBrowser,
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
			$media = $found[$item->getMediaType()][$item->getMediaId()] ?? self::unavailable($item);
			if ($media !== null) {
				$resolved[] = ['itemId' => $item->getId(), 'type' => $item->getMediaType(), 'media' => $media];
			}
		}
		return $resolved;
	}

	/**
	 * Up to four different pictures from the items, in order, for the
	 * playlist's mosaic. Each item's picture is the first of these fields it
	 * has, as the apps pick it.
	 *
	 * @param list<array{itemId: int, type: string, media: array<string, mixed>}> $items
	 * @return list<string>
	 */
	public static function coversIn(array $items): array {
		$covers = [];
		foreach ($items as $item) {
			foreach (['albumArt', 'thumbnail', 'image', 'favicon', 'cover'] as $key) {
				/** @var mixed $url */
				$url = $item['media'][$key] ?? null;
				if (is_string($url) && $url !== '') {
					if (!in_array($url, $covers, true)) {
						$covers[] = $url;
					}
					break;
				}
			}
			if (count($covers) === 4) {
				break;
			}
		}
		return $covers;
	}

	/**
	 * A station that can't be found any more, as it was when it was added
	 *
	 * @return array<string, mixed>|null
	 */
	private static function unavailable(PlaylistItem $item): ?array {
		$data = $item->getMediaType() === 'radio' ? $item->getMediaData() : null;
		/** @var mixed $media */
		$media = $data !== null ? json_decode($data, true) : null;
		if (!is_array($media)) {
			return null;
		}
		/** @var array<string, mixed> $media */
		$media['remoteUuid'] = $item->getMediaId();
		$media['unavailable'] = true;
		return $media;
	}

	/**
	 * A playlist's rules, or null for a playlist of chosen items
	 *
	 * @return SmartRules|null
	 */
	public function rulesOf(Playlist $playlist): ?array {
		$json = $playlist->getRules();
		if ($json === null) {
			return null;
		}
		/** @var mixed $decoded */
		$decoded = json_decode($json, true);
		return SmartPlaylistRules::clean(is_array($decoded) ? $decoded : []);
	}

	/**
	 * What a playlist holds now: its chosen items, or what its rules pick out
	 *
	 * @return list<array{itemId: int, type: string, media: array<string, mixed>}>
	 */
	public function itemsOf(string $userId, Playlist $playlist): array {
		$rules = $this->rulesOf($playlist);
		return $rules !== null
			? $this->evaluate($userId, $rules)
			: $this->resolve($userId, $this->items->findForPlaylist($playlist->getId()));
	}

	/**
	 * A playlist as an M3U8 file
	 *
	 * @param string|null $filesBase Where the user's files are served, for a
	 *                               playlist read away from them; without it,
	 *                               files are given by their path in the user's storage
	 */
	public function m3uFor(string $userId, Playlist $playlist, ?string $filesBase = null): string {
		$entries = $this->m3uEntries($userId, $this->itemsOf($userId, $playlist));
		if ($filesBase !== null) {
			foreach ($entries as &$entry) {
				if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $entry['location']) !== 1) {
					$entry['location'] = $filesBase . implode('/', array_map('rawurlencode', explode('/', $entry['location'])));
				}
			}
			unset($entry);
		}
		return M3u::build($entries);
	}

	/**
	 * What a smart playlist's rules pick out right now
	 *
	 * @param SmartRules $rules
	 * @return list<array{itemId: int, type: string, media: array<string, mixed>}> Item ids are 0: the entries aren't stored
	 */
	public function evaluate(string $userId, array $rules): array {
		$type = $rules['type'];
		$ids = $type === 'podcast' ? $this->matchingEpisodes($userId, $rules) : $this->matchingFiles($userId, $rules);
		$found = $this->lookUp($userId, $type, array_map('strval', $ids));
		$items = [];
		foreach ($ids as $id) {
			$media = $found[$id] ?? null;
			if ($media !== null) {
				$items[] = ['itemId' => 0, 'type' => $type, 'media' => $media];
			}
		}
		return $items;
	}

	/**
	 * Songs or videos matching the rules, in the rules' order
	 *
	 * @param SmartRules $rules
	 * @return list<int>
	 */
	private function matchingFiles(string $userId, array $rules): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from(Application::tableName($rules['type'] === 'video' ? 'videos' : 'music'))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		if ($rules['genre'] !== null) {
			$qb->andWhere($qb->expr()->iLike('genre', $qb->createNamedParameter('%' . $this->db->escapeLikeParameter($rules['genre']) . '%')));
		}
		if ($rules['artist'] !== null) {
			$like = $qb->createNamedParameter('%' . $this->db->escapeLikeParameter($rules['artist']) . '%');
			$qb->andWhere($qb->expr()->orX($qb->expr()->iLike('artist', $like), $qb->expr()->iLike('album_artist', $like)));
		}
		if ($rules['yearFrom'] !== null) {
			$qb->andWhere($qb->expr()->gte('year', $qb->createNamedParameter($rules['yearFrom'], IQueryBuilder::PARAM_INT)));
		}
		if ($rules['yearTo'] !== null) {
			$qb->andWhere($qb->expr()->lte('year', $qb->createNamedParameter($rules['yearTo'], IQueryBuilder::PARAM_INT)));
		}
		if ($rules['addedWithinDays'] !== null) {
			$qb->andWhere($qb->expr()->gte('mtime', $qb->createNamedParameter(time() - $rules['addedWithinDays'] * 86400, IQueryBuilder::PARAM_INT)));
		}
		$this->order($qb, $rules, 'mtime', 'title');
		return $this->ids($qb, $rules);
	}

	/**
	 * Episodes of subscribed podcasts matching the rules, in the rules' order
	 *
	 * @param SmartRules $rules
	 * @return list<int>
	 */
	private function matchingEpisodes(string $userId, array $rules): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('e.id', 'e.guid', 'e.duration')
			->from(Application::tableName('podcast_eps'), 'e')
			->innerJoin('e', Application::tableName('podcast_subs'), 's', $qb->expr()->eq('s.id', 'e.subscription_id'))
			->where($qb->expr()->eq('e.user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('s.subscribed', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)));
		if ($rules['addedWithinDays'] !== null) {
			// Dates are compared as text, which sorts the same as the dates
			$since = gmdate('Y-m-d H:i:s', time() - $rules['addedWithinDays'] * 86400);
			$qb->andWhere($qb->expr()->gte('e.pub_date', $qb->createNamedParameter($since)));
		}
		$this->order($qb, $rules, 'e.pub_date', 'e.title');
		$ids = $this->ids($qb, $rules, $rules['unplayedOnly'] ? 5 : 1);
		if (!$rules['unplayedOnly'] || $ids === []) {
			return array_slice($ids, 0, $rules['limit']);
		}
		// Played is worked out from listening history, as everywhere else
		$episodes = $this->lookUpEpisodes($userId, $ids);
		$plays = $this->plays->findLatestPlays($userId, array_values(array_filter(array_map(fn (PodcastEpisode $e) => (string)$e->getGuid(), $episodes))));
		$unplayed = [];
		foreach ($ids as $id) {
			$episode = $episodes[$id] ?? null;
			$play = $episode !== null ? ($plays[(string)$episode->getGuid()] ?? null) : null;
			if ($episode !== null && ($play === null || !$this->picker->isFinished($episode, $play))) {
				$unplayed[] = $id;
			}
		}
		return array_slice($unplayed, 0, $rules['limit']);
	}

	/**
	 * @param SmartRules $rules
	 */
	private function order(IQueryBuilder $qb, array $rules, string $dateColumn, string $titleColumn): void {
		match ($rules['sort']) {
			'title' => $qb->orderBy($titleColumn, 'ASC'),
			// Random picks are shuffled once the matches are in
			'random' => $qb->orderBy($dateColumn, 'DESC'),
			default => $qb->orderBy($dateColumn, 'DESC'),
		};
	}

	/**
	 * @param SmartRules $rules
	 * @param int $factor How many more than the limit to fetch, for filtering afterwards
	 * @return list<int>
	 */
	private function ids(IQueryBuilder $qb, array $rules, int $factor = 1): array {
		// A random pick draws from a wide pool, not just the newest
		$qb->setMaxResults($rules['sort'] === 'random' ? 5000 : $rules['limit'] * $factor);
		$result = $qb->executeQuery();
		$ids = [];
		while (($row = $result->fetch()) !== false) {
			$ids[] = (int)$row['id'];
		}
		$result->closeCursor();
		if ($rules['sort'] === 'random') {
			shuffle($ids);
			$ids = array_slice($ids, 0, $rules['limit'] * $factor);
		}
		return $ids;
	}

	/**
	 * @param list<int> $ids
	 * @return array<int, PodcastEpisode>
	 */
	private function lookUpEpisodes(string $userId, array $ids): array {
		$episodes = [];
		foreach (array_chunk($ids, 500) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from(Application::tableName('podcast_eps'))
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->in('id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			$result = $qb->executeQuery();
			while (($row = $result->fetch()) !== false) {
				$episodes[(int)$row['id']] = PodcastEpisode::fromRow($row);
			}
			$result->closeCursor();
		}
		return $episodes;
	}

	/**
	 * A matcher over the user's library, for reading M3U playlists made elsewhere
	 */
	public function m3uMatcher(string $userId): M3uMatcher {
		$prefix = '/' . $userId . '/files/';
		$files = [];
		foreach ([['music', 'track', true], ['videos', 'video', false]] as [$table, $type, $hasArtists]) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('id', 'path', 'title')->from(Application::tableName($table))
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
			if ($hasArtists) {
				$qb->addSelect('artist', 'album_artist');
			}
			$result = $qb->executeQuery();
			while (($row = $result->fetch()) !== false) {
				$path = (string)$row['path'];
				$files[] = [
					'type' => $type,
					'id' => (int)$row['id'],
					'path' => str_starts_with($path, $prefix) ? substr($path, strlen($prefix)) : ltrim($path, '/'),
					'title' => isset($row['title']) && $row['title'] !== '' ? (string)$row['title'] : null,
					'artist' => isset($row['artist']) && $row['artist'] !== '' ? (string)$row['artist'] : null,
					'albumArtist' => isset($row['album_artist']) && $row['album_artist'] !== '' ? (string)$row['album_artist'] : null,
				];
			}
			$result->closeCursor();
		}

		$urls = [];
		$qb = $this->db->getQueryBuilder();
		$qb->select('remote_uuid', 'stream_url')->from(Application::tableName('radio_stations'))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$urls[(string)$row['stream_url']] = ['type' => 'radio', 'id' => (string)$row['remote_uuid']];
		}
		$result->closeCursor();
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'media_url')->from(Application::tableName('podcast_eps'))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->isNotNull('media_url'));
		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$urls[(string)$row['media_url']] = ['type' => 'podcast', 'id' => (string)$row['id']];
		}
		$result->closeCursor();
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'video_id')->from(Application::tableName('youtube_videos'))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$urls['https://www.youtube.com/watch?v=' . (string)$row['video_id']] = ['type' => 'youtube', 'id' => (string)$row['id']];
		}
		$result->closeCursor();

		return new M3uMatcher($files, $urls);
	}

	/**
	 * Playlist entries as M3U lines: files by their path in the user's files,
	 * episodes and stations by their web address
	 *
	 * @param list<array{itemId: int, type: string, media: array<string, mixed>}> $items
	 * @return list<array{location: string, title: ?string, duration: ?int}>
	 */
	public function m3uEntries(string $userId, array $items): array {
		$prefix = '/' . $userId . '/files/';
		$entries = [];
		foreach ($items as $item) {
			$media = $item['media'];
			$location = match ($item['type']) {
				'track', 'video' => (string)($media['path'] ?? ''),
				'youtube' => (string)($media['url'] ?? ''),
				'podcast' => (string)($media['media_url'] ?? ''),
				'chapter' => (string)($media['path'] ?? ''),
				'radio' => (string)($media['streamUrl'] ?? ''),
				default => '',
			};
			if ($location === '') {
				continue;
			}
			if (str_starts_with($location, $prefix)) {
				$location = substr($location, strlen($prefix));
			}
			$title = is_string($media['title'] ?? null) ? $media['title'] : (is_string($media['name'] ?? null) ? $media['name'] : null);
			$artist = is_string($media['artist'] ?? null) && $media['artist'] !== '' ? $media['artist'] : null;
			$duration = is_int($media['duration'] ?? null) && $media['duration'] > 0 ? $media['duration'] : null;
			$entries[] = [
				'location' => $location,
				'title' => $artist !== null && $title !== null ? $artist . ' - ' . $title : $title,
				'duration' => $duration,
			];
		}
		return $entries;
	}

	/**
	 * The media, when the user has it (or, for a station, radio-browser lists
	 * it), so only real things go in a playlist
	 *
	 * @return array<string, mixed>|null
	 */
	public function find(string $userId, string $type, string $id): ?array {
		return $this->lookUp($userId, $type, [$id])[$id] ?? null;
	}

	/**
	 * @param list<string> $ids
	 * @return array<array-key, array<string, mixed>> Media JSON by id (numeric ids come back as int keys)
	 */
	private function lookUp(string $userId, string $type, array $ids): array {
		if ($type === 'chapter') {
			return $this->lookUpChapters($userId, $ids);
		}
		/** @var array{0: string, 1: string, 2: class-string<Track|PodcastEpisode|Video|YouTubeVideo|RadioStation>}|null $spec */
		$spec = match ($type) {
			'track' => ['music', 'id', Track::class],
			'podcast' => ['podcast_eps', 'id', PodcastEpisode::class],
			'video' => ['videos', 'id', Video::class],
			'youtube' => ['youtube_videos', 'id', YouTubeVideo::class],
			'radio' => ['radio_stations', 'remote_uuid', RadioStation::class],
			default => null,
		};
		if ($spec === null || $ids === []) {
			return [];
		}
		[$table, $column, $entity] = $spec;
		$numeric = $column === 'id';
		$found = [];
		/** @var array<string, PodcastEpisode> $episodes */
		$episodes = [];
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
				if ($media instanceof PodcastEpisode) {
					$episodes[$key] = $media;
				}
			}
			$result->closeCursor();
		}

		if ($type === 'radio') {
			$missing = array_values(array_filter($ids, fn (string $id) => !isset($found[$id])));
			foreach ($missing === [] ? [] : $this->radioBrowser->stations($missing) as $uuid => $station) {
				if ($station !== null) {
					$found[$uuid] = $this->json($type, $station);
				}
			}
		}

		// Played, worked out from listening history as on the podcast's own page
		if ($episodes !== []) {
			$plays = $this->plays->findLatestPlays($userId, array_values(array_map(fn (PodcastEpisode $e) => (string)$e->getGuid(), $episodes)));
			foreach ($episodes as $key => $episode) {
				$play = $plays[(string)$episode->getGuid()] ?? null;
				$found[$key]['played'] = $play !== null && $this->picker->isFinished($episode, $play);
				// How far in the listener got, in seconds
				$found[$key]['elapsed'] = $play?->getPosition();
			}
		}
		return $found;
	}

	/**
	 * Audiobook chapters, named "bookId:position", as queue items that play
	 * from the chapter's start to its end within the book's file
	 *
	 * @param list<string> $ids
	 * @return array<string, array<string, mixed>>
	 */
	private function lookUpChapters(string $userId, array $ids): array {
		$wanted = [];
		foreach ($ids as $id) {
			if (preg_match('/^(\d+):(\d+)$/', $id, $m)) {
				$wanted[(int)$m[1]][] = (int)$m[2];
			}
		}
		if ($wanted === []) {
			return [];
		}

		$books = [];
		foreach (array_chunk(array_keys($wanted), 500) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from(Application::tableName('books'))
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->in('id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			$result = $qb->executeQuery();
			while (($row = $result->fetch()) !== false) {
				$book = Book::fromRow($row);
				$books[$book->getId()] = $book;
			}
			$result->closeCursor();
		}
		$authorIds = array_values(array_filter(array_map(fn (Book $b) => $b->getAuthorId(), $books), fn (?int $id) => $id !== null));
		$authors = $this->entities->findByIds($authorIds);

		$found = [];
		foreach ($books as $bookId => $book) {
			$files = [];
			$listened = array_flip($this->listened->positions($userId, $bookId));
			// Where the listener is in the book, from its start; each chapter's start is counted the same way
			$here = $this->progress->findForBook($userId, $bookId)?->getBookPositionMs();
			$fileStart = [];
			$total = 0;
			$cover = $book->getCover();
			$hasCover = $cover !== null && $cover !== '';
			$authorId = $book->getAuthorId();
			$author = $authorId !== null ? ($authors[$authorId] ?? null)?->getName() : null;
			foreach ($this->chapters->findByBookId($bookId) as $chapter) {
				$path = $chapter->getPath();
				$files[$path] ??= count($files);
				$fileStart[$path] ??= $total;
				$total += $chapter->getDurationMs();
				if (!in_array($chapter->getPosition(), $wanted[$bookId], true)) {
					continue;
				}
				$start = $fileStart[$path] + $chapter->getStartMs();
				$inside = $here !== null && $here > $start && $here < $start + $chapter->getDurationMs();
				$id = $bookId . ':' . $chapter->getPosition();
				$title = $chapter->getTitle();
				$found[$id] = [
					'id' => $id,
					'bookId' => $bookId,
					'cover' => $hasCover ? $this->urlGenerator->linkToOCSRouteAbsolute('jukebox.audiobook.cover', ['id' => $bookId]) : null,
					'position' => $chapter->getPosition(),
					'fileIndex' => $files[$path],
					'title' => $title !== null && $title !== '' ? $title : 'Chapter ' . ($chapter->getPosition() + 1),
					'artist' => $author,
					'album' => $book->getTitle(),
					'path' => $path,
					'duration' => (int)round($chapter->getDurationMs() / 1000),
					'startAt' => $chapter->getStartMs() / 1000,
					'endAt' => ($chapter->getStartMs() + $chapter->getDurationMs()) / 1000,
					'played' => isset($listened[$chapter->getPosition()]),
					// How far into this chapter the listener's place in the book is, in seconds
					'elapsed' => $inside ? (int)round(($here - $start) / 1000) : null,
				];
			}
		}
		return $found;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function json(string $type, Track|PodcastEpisode|Video|YouTubeVideo|RadioStation $media): array {
		/** @var array<string, mixed> $json */
		$json = $media->jsonSerialize();
		if ($type === 'track' && $media instanceof Track) {
			$json['albumArt'] = $media->getAlbumArtUrl();
		}
		// What a playlist shows each entry with, as the media's own pages do
		if ($type === 'video' && $media instanceof Video) {
			// PostgreSQL hands a blob over as a stream
			/** @var mixed $thumbnail */
			$thumbnail = $media->getThumbnail();
			if (is_resource($thumbnail)) {
				$thumbnail = stream_get_contents($thumbnail);
			}
			$version = is_string($thumbnail) && $thumbnail !== '' ? substr(hash('xxh128', $thumbnail), 0, 12) : (string)$media->getMtime();
			$json['thumbnail'] = $this->urlGenerator->linkToOCSRouteAbsolute('jukebox.video.poster', ['id' => $media->getId()]) . '?v=' . $version;
		}
		if ($type === 'podcast' && $media instanceof PodcastEpisode) {
			$json['image'] = $this->urlGenerator->linkToOCSRouteAbsolute('jukebox.podcast.cover', ['id' => $media->getSubscriptionId()]);
		}
		// The full tag dump is never shown
		unset($json['rawData']);
		return $json;
	}
}
