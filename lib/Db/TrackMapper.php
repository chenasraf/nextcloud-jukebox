<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use OCA\Jukebox\AppInfo\Application;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * @template-extends QBMapper<Track>
 */
class TrackMapper extends QBMapper {
	use DeletesMissingPaths;

	public function __construct(
		IDBConnection $db,
		private LoggerInterface $logger,
	) {
		parent::__construct($db, Application::tableName('music'), Track::class);
	}

	/**
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException
	 * @throws DoesNotExistException
	 */
	public function find(string $userId, string $id): Track {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT))
			)
			->andWhere(
				$qb->expr()->eq('user_id', $qb->createNamedParameter($userId))
			);
		return $this->findEntity($qb);
	}

	/**
	 * Find all music entries for a specific user
	 *
	 * @param string $userId
	 * @return array<Track>
	 */
	public function findByUserId(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()->eq('user_id', $qb->createNamedParameter($userId))
			);

		return $this->findEntities($qb);
	}

	/**
	 * @return array<Track>
	 */
	public function findAll(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName());
		return $this->findEntities($qb);
	}

	/**
	 * @param string $userId
	 * @param string $query
	 * @return array<Track>
	 */
	public function searchMusic(string $userId, string $query): array {
		$qb = $this->db->getQueryBuilder();
		$expr = $qb->expr();

		$searchExpr = $expr->orX(
			$expr->iLike('title', $qb->createNamedParameter('%' . $query . '%')),
			$expr->iLike('artist', $qb->createNamedParameter('%' . $query . '%')),
			$expr->iLike('album', $qb->createNamedParameter('%' . $query . '%'))
		);

		$qb->select('*')
			->from($this->getTableName())
			->where(
				$expr->andX(
					$expr->eq('user_id', $qb->createNamedParameter($userId)),
					$searchExpr
				)
			);

		return $this->findEntities($qb);
	}

	/**
	 * @param string $userId
	 * @param string $artist
	 * @param string $album
	 * @return array<Track>
	 */
	public function findByAlbum(string $userId, string $artist, string $album): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()->andX(
					$qb->expr()->eq('user_id', $qb->createNamedParameter($userId)),
					$qb->expr()->eq('album', $qb->createNamedParameter($album)),
					$qb->expr()->eq('album_artist', $qb->createNamedParameter($artist)),
				)
			)
			// Untagged discs count as the first and untagged tracks go last, the same on every database
			->orderBy($qb->createFunction('COALESCE(`disc_number`, 1)'))
			->addOrderBy($qb->createFunction('COALESCE(`track_number`, 2147483647)'))
			->addOrderBy('title');
		return $this->findEntities($qb);
	}

	/**
	 * @param string $userId
	 * @param string $artist
	 * @return array<Track>
	 */
	public function findByArtist(string $userId, string $artist): array {
		$qb = $this->db->getQueryBuilder();
		$expr = $qb->expr();

		$qb->select('*')
			->from($this->getTableName())
			->where(
				$expr->andX(
					$expr->eq('user_id', $qb->createNamedParameter($userId)),
					$expr->orX(
						$expr->eq('artist', $qb->createNamedParameter($artist)),
						$expr->eq('album_artist', $qb->createNamedParameter($artist))
					)
				)
			);
		return $this->findEntities($qb);
	}

	/**
	 * @param string $userId
	 * @param string $path
	 * @return Track|null
	 */
	public function findByUserIdAndPath(string $userId, string $path): ?Track {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()->andX(
					$qb->expr()->eq('user_id', $qb->createNamedParameter($userId)),
					$qb->expr()->eq('path', $qb->createNamedParameter($path))
				)
			)
			->setMaxResults(1);

		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * Group media entries by artist name for the current user.
	 *
	 * @param string $userId
	 * @return array<array{name: string, cover: string|null, genre: string|null}>
	 */
	public function listGroupedArtists(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$expr = $qb->expr();

		// The scanner stores a missing album artist as '', so fall back on that too
		$qb->selectAlias(
			$qb->createFunction("COALESCE(NULLIF(`album_artist`, ''), `artist`)"),
			'name'
		)
			// Aggregating the blob itself fails on PostgreSQL before 18 (no min(bytea)),
			// so pick a row id here and load the covers in a second query
			->selectAlias($qb->createFunction('MIN(CASE WHEN `album_art` IS NOT NULL THEN `id` END)'), 'art_id')
			->selectAlias($qb->createFunction('MIN(`genre`)'), 'genre')
			->from($this->getTableName())
			->where(
				$qb->expr()->andX(
					$expr->eq('user_id', $qb->createNamedParameter($userId)),
					$expr->isNotNull('artist'),
					$expr->neq('artist', $qb->createNamedParameter(''))
				)
			)
			->orderBy('name')
			->groupBy('name');

		$stmt = $qb->executeQuery();
		$rows = $stmt->fetchAll();
		$stmt->closeCursor();

		$artIds = array_values(array_filter(array_map(fn (array $row) => $row['art_id'] === null ? null : (int)$row['art_id'], $rows)));
		$covers = $this->findAlbumArtByIds($artIds);

		return array_map(fn (array $row) => [
			'name' => (string)$row['name'],
			'cover' => $row['art_id'] === null ? null : $this->getImageBlobBase64($covers[(int)$row['art_id']] ?? null),
			'genre' => $row['genre'] ?? null,
		], $rows);
	}

	/**
	 * Genres in a user's library, with how many tracks carry each and a cover.
	 *
	 * @return list<array{name: string, trackCount: int, cover: string|null}>
	 */
	public function listGenres(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('genre')
			->selectAlias($qb->func()->count('id'), 'track_count')
			// Same reason as listGroupedArtists: never aggregate the blob itself
			->selectAlias($qb->createFunction('MIN(CASE WHEN `album_art` IS NOT NULL THEN `id` END)'), 'art_id')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->isNotNull('genre'))
			->andWhere($qb->expr()->neq('genre', $qb->createNamedParameter('')))
			->groupBy('genre');
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		/** @var array<string, array{name: string, trackCount: int, artId: int|null}> $genres */
		$genres = [];
		foreach ($rows as $row) {
			foreach (self::splitGenres((string)$row['genre']) as $name) {
				$key = mb_strtolower($name);
				$genres[$key] ??= ['name' => $name, 'trackCount' => 0, 'artId' => null];
				$genres[$key]['trackCount'] += (int)$row['track_count'];
				$genres[$key]['artId'] ??= $row['art_id'] === null ? null : (int)$row['art_id'];
			}
		}
		uasort($genres, fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']));

		$covers = $this->findAlbumArtByIds(array_values(array_filter(array_column($genres, 'artId'))));
		return array_values(array_map(fn (array $g) => [
			'name' => $g['name'],
			'trackCount' => $g['trackCount'],
			'cover' => $g['artId'] === null ? null : $this->getImageBlobBase64($covers[$g['artId']] ?? null),
		], $genres));
	}

	/**
	 * A user's tracks tagged with a genre, matched case-insensitively against
	 * each genre in the tag ("Hip Hop" does not match "Hip Hop/Rap").
	 *
	 * @return list<Track>
	 */
	public function findByGenre(string $userId, string $genre): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->iLike('genre', $qb->createNamedParameter('%' . $this->db->escapeLikeParameter($genre) . '%')))
			->orderBy('path');

		$wanted = mb_strtolower(trim($genre));
		return array_values(array_filter(
			$this->findEntities($qb),
			fn (Track $track) => in_array($wanted, array_map('mb_strtolower', self::splitGenres($track->getGenre())), true),
		));
	}

	/**
	 * Tags often hold several genres separated by ';'. '/' is not a separator:
	 * names like "Hip Hop/Rap" use it.
	 *
	 * @return list<string>
	 */
	public static function splitGenres(?string $genre): array {
		if ($genre === null) {
			return [];
		}
		return array_values(array_filter(array_map('trim', explode(';', $genre)), fn (string $g) => $g !== ''));
	}

	/**
	 * @param list<int> $ids
	 * @return array<int, string|resource> Album art by track id
	 */
	private function findAlbumArtByIds(array $ids): array {
		$covers = [];
		foreach (array_chunk($ids, 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('id', 'album_art')
				->from($this->getTableName())
				->where($qb->expr()->in('id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			$result = $qb->executeQuery();
			while ($row = $result->fetch()) {
				$covers[(int)$row['id']] = $row['album_art'];
			}
			$result->closeCursor();
		}
		return $covers;
	}

	/**
	 * Returns the base64-encoded version of an image blob
	 *
	 * @param string|null $image An image blob, typically from the database
	 * @return string|null data URI like 'data:image/jpeg;base64,...' or null if no art
	 */
	/**
	 * @param string|resource|null $image Raw image; PostgreSQL returns bytea columns as streams
	 */
	private function getImageBlobBase64(mixed $image): ?string {
		if (is_resource($image)) {
			$image = stream_get_contents($image);
		}
		if (!is_string($image) || $image === '') {
			return null;
		}
		$mime = 'image/jpeg';
		if (str_starts_with($image, "\x89PNG")) {
			$mime = 'image/png';
		} elseif (str_starts_with($image, 'GIF')) {
			$mime = 'image/gif';
		}
		return 'data:' . $mime . ';base64,' . base64_encode($image);
	}
}
