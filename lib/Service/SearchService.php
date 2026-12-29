<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\AppInfo\Application;
use OCA\Jukebox\Http\PathSlug;
use OCA\Jukebox\ResponseDefinitions;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Finds a user's media of every kind by name, as one list of results that
 * each link to their page in the app.
 *
 * @psalm-import-type JukeboxSearchResult from ResponseDefinitions
 */
class SearchService {
	public const TYPES = ['track', 'album', 'artist', 'podcast', 'episode', 'audiobook', 'video', 'radio'];

	public function __construct(
		private IDBConnection $db,
	) {
	}

	/**
	 * @param list<string> $types Kinds to search; all when empty
	 * @param int $limit Most results per kind
	 * @return list<JukeboxSearchResult> Grouped by kind, in TYPES order
	 */
	public function search(string $userId, string $query, array $types = [], int $limit = 10): array {
		$query = trim($query);
		if (mb_strlen($query) < 2) {
			return [];
		}
		$like = '%' . $this->db->escapeLikeParameter($query) . '%';
		$wanted = $types === [] ? self::TYPES : array_values(array_intersect(self::TYPES, $types));

		$results = [];
		foreach ($wanted as $type) {
			array_push($results, ...match ($type) {
				'track' => $this->tracks($userId, $like, $limit),
				'album' => $this->albums($userId, $like, $limit),
				'artist' => $this->artists($userId, $like, $limit),
				'podcast' => $this->podcasts($userId, $like, $limit),
				'episode' => $this->episodes($userId, $like, $limit),
				'audiobook' => $this->audiobooks($userId, $like, $limit),
				'video' => $this->videos($userId, $like, $limit),
				'radio' => $this->radio($userId, $like, $limit),
			});
		}
		return $results;
	}

	/** @return list<JukeboxSearchResult> */
	private function tracks(string $userId, string $like, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'title', 'artist', 'album', 'album_artist')
			->from(Application::tableName('music'))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->iLike('title', $qb->createNamedParameter($like)),
				$qb->expr()->iLike('artist', $qb->createNamedParameter($like)),
			))
			->orderBy('title')
			->setMaxResults($limit);
		return array_map(function (array $row): array {
			$albumArtist = (string)($row['album_artist'] ?: $row['artist']);
			return [
				'type' => 'track',
				'id' => (string)$row['id'],
				'title' => (string)$row['title'],
				'subtitle' => self::join([$row['artist'], $row['album']]),
				// A track opens on its album, where it can be played in context
				'path' => '/albums/' . PathSlug::encode($albumArtist) . '/' . PathSlug::encode((string)$row['album']),
			];
		}, $this->rows($qb));
	}

	/** @return list<JukeboxSearchResult> */
	private function albums(string $userId, string $like, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$artist = $qb->createFunction("COALESCE(NULLIF(album_artist, ''), artist)");
		$qb->selectAlias($artist, 'album_artist_name')
			->addSelect('album')
			->from(Application::tableName('music'))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->iLike('album', $qb->createNamedParameter($like)))
			->groupBy('album')
			->addGroupBy($artist)
			->orderBy('album')
			->setMaxResults($limit);
		return array_map(fn (array $row): array => [
			'type' => 'album',
			'id' => (string)$row['album_artist_name'] . '|' . (string)$row['album'],
			'title' => (string)$row['album'],
			'subtitle' => (string)$row['album_artist_name'],
			'path' => '/albums/' . PathSlug::encode((string)$row['album_artist_name']) . '/' . PathSlug::encode((string)$row['album']),
		], $this->rows($qb));
	}

	/** @return list<JukeboxSearchResult> */
	private function artists(string $userId, string $like, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$artist = $qb->createFunction("COALESCE(NULLIF(album_artist, ''), artist)");
		$qb->selectAlias($artist, 'name')
			->from(Application::tableName('music'))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->iLike('album_artist', $qb->createNamedParameter($like)),
				$qb->expr()->iLike('artist', $qb->createNamedParameter($like)),
			))
			->groupBy($artist)
			->orderBy('name')
			->setMaxResults($limit);
		return array_map(fn (array $row): array => [
			'type' => 'artist',
			'id' => (string)$row['name'],
			'title' => (string)$row['name'],
			'subtitle' => null,
			'path' => '/artists/' . PathSlug::encode((string)$row['name']),
		], $this->rows($qb));
	}

	/** @return list<JukeboxSearchResult> */
	private function podcasts(string $userId, string $like, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'title', 'author')
			->from(Application::tableName('podcast_subs'))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('subscribed', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->iLike('title', $qb->createNamedParameter($like)),
				$qb->expr()->iLike('author', $qb->createNamedParameter($like)),
			))
			->orderBy('title')
			->setMaxResults($limit);
		return array_map(fn (array $row): array => [
			'type' => 'podcast',
			'id' => (string)$row['id'],
			'title' => (string)$row['title'],
			'subtitle' => $row['author'] !== null ? (string)$row['author'] : null,
			'path' => '/podcasts/' . (string)$row['id'],
		], $this->rows($qb));
	}

	/** @return list<JukeboxSearchResult> */
	private function episodes(string $userId, string $like, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('e.id', 'e.title', 'e.subscription_id')
			->selectAlias('s.title', 'podcast_title')
			->from(Application::tableName('podcast_eps'), 'e')
			->innerJoin('e', Application::tableName('podcast_subs'), 's', $qb->expr()->eq('s.id', 'e.subscription_id'))
			->where($qb->expr()->eq('e.user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('s.subscribed', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->iLike('e.title', $qb->createNamedParameter($like)))
			->orderBy('e.pub_date', 'DESC')
			->setMaxResults($limit);
		return array_map(fn (array $row): array => [
			'type' => 'episode',
			'id' => (string)$row['id'],
			'title' => (string)$row['title'],
			'subtitle' => (string)$row['podcast_title'],
			'path' => '/podcasts/' . (string)$row['subscription_id'],
		], $this->rows($qb));
	}

	/** @return list<JukeboxSearchResult> */
	private function audiobooks(string $userId, string $like, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('b.id', 'b.title')
			->selectAlias('a.name', 'author')
			->from(Application::tableName('books'), 'b')
			->leftJoin('b', Application::tableName('entities'), 'a', $qb->expr()->eq('a.id', 'b.author_id'))
			->where($qb->expr()->eq('b.user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->iLike('b.title', $qb->createNamedParameter($like)),
				$qb->expr()->iLike('a.name', $qb->createNamedParameter($like)),
			))
			->orderBy('b.title')
			->setMaxResults($limit);
		return array_map(fn (array $row): array => [
			'type' => 'audiobook',
			'id' => (string)$row['id'],
			'title' => (string)$row['title'],
			'subtitle' => $row['author'] !== null ? (string)$row['author'] : null,
			'path' => '/audiobooks/' . (string)$row['id'],
		], $this->rows($qb));
	}

	/** @return list<JukeboxSearchResult> */
	private function videos(string $userId, string $like, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'title', 'path')
			->from(Application::tableName('videos'))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->iLike('title', $qb->createNamedParameter($like)),
				$qb->expr()->iLike('path', $qb->createNamedParameter($like)),
			))
			->orderBy('title')
			->setMaxResults($limit);
		return array_map(fn (array $row): array => [
			'type' => 'video',
			'id' => (string)$row['id'],
			'title' => (string)($row['title'] ?: basename((string)$row['path'])),
			'subtitle' => null,
			'path' => '/videos/' . (string)$row['id'],
		], $this->rows($qb));
	}

	/** @return list<JukeboxSearchResult> */
	private function radio(string $userId, string $like, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('remote_uuid', 'name', 'country')
			->from(Application::tableName('radio_stations'))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->iLike('name', $qb->createNamedParameter($like)))
			->orderBy('name')
			->setMaxResults($limit);
		return array_map(fn (array $row): array => [
			'type' => 'radio',
			// A station goes by its Radio Browser UUID, as in playlists and the queue
			'id' => (string)$row['remote_uuid'],
			'title' => (string)$row['name'],
			'subtitle' => $row['country'] !== null ? (string)$row['country'] : null,
			'path' => '/radio',
		], $this->rows($qb));
	}

	/** @return list<array<string, mixed>> */
	private function rows(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		return array_values($rows);
	}

	/** @param list<mixed> $parts */
	private static function join(array $parts): ?string {
		$parts = array_filter(array_map(fn ($p) => trim((string)$p), $parts), fn (string $p) => $p !== '');
		return $parts === [] ? null : implode(' · ', $parts);
	}
}
