<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Integration\Db;

use OCA\Jukebox\Db\Track;
use OCA\Jukebox\Db\TrackMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

/**
 * Runs against the server's real database, so it covers each driver's blob
 * handling (PostgreSQL returns bytea columns as streams).
 */
class TrackMapperTest extends TestCase {
	private const USER = 'jukebox-test-user';
	private const OTHER_USER = 'jukebox-test-other';

	/** JPEG header bytes: invalid UTF-8, which a text-typed parameter rejects on PostgreSQL */
	private const ART = "\xff\xd8\xff\xe0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xff\xd9";

	private TrackMapper $mapper;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = Server::get(TrackMapper::class);
		$this->deleteTestRows();
	}

	protected function tearDown(): void {
		$this->deleteTestRows();
		parent::tearDown();
	}

	public function testBinaryAlbumArtRoundTrips(): void {
		$saved = $this->mapper->insert($this->track('/' . self::USER . '/files/Music/a.mp3'));

		$loaded = $this->mapper->find(self::USER, (string)$saved->getId());

		$this->assertSame(self::ART, $loaded->getAlbumArt());
		$this->assertSame(self::ART, $loaded->getAlbumArt());
		$this->assertStringContainsString('/music/tracks/' . $saved->getId() . '/art?v=', (string)$loaded->getAlbumArtUrl());
	}

	public function testUpdatingATrackKeepsItsAlbumArt(): void {
		$saved = $this->mapper->insert($this->track('/' . self::USER . '/files/Music/a.mp3'));

		$loaded = $this->mapper->find(self::USER, (string)$saved->getId());
		$loaded->setTitle('Renamed');
		$this->mapper->update($loaded);

		$reloaded = $this->mapper->find(self::USER, (string)$saved->getId());
		$this->assertSame('Renamed', $reloaded->getTitle());
		$this->assertSame(self::ART, $reloaded->getAlbumArt());
	}

	public function testGroupedArtistsCarryTheCover(): void {
		$this->mapper->insert($this->track('/' . self::USER . '/files/Music/a.mp3'));
		$this->mapper->insert($this->track('/' . self::USER . '/files/Music/b.mp3'));

		$artists = $this->mapper->listGroupedArtists(self::USER);

		$this->assertCount(1, $artists);
		$this->assertSame('Test Artist', $artists[0]['name']);
		$this->assertStringContainsString('/art?v=', (string)$artists[0]['cover']);
	}

	public function testGroupedArtistsFallBackToTheTrackArtist(): void {
		$track = $this->track('/' . self::USER . '/files/Music/a.mp3');
		$track->setAlbumArtist('');
		$track->setArtist('Only Track Artist');
		$track->setAlbumArt(null);
		$this->mapper->insert($track);

		$artists = $this->mapper->listGroupedArtists(self::USER);

		$this->assertSame([['name' => 'Only Track Artist', 'cover' => null, 'genre' => null, 'trackCount' => 1, 'added' => 1_700_000_000]], $artists);
	}

	public function testGroupedArtistsCountTheirTracksAndTheNewest(): void {
		$this->mapper->insert($this->track('/' . self::USER . '/files/Music/a.mp3'));
		$newer = $this->track('/' . self::USER . '/files/Music/b.mp3');
		$newer->setMtime(1_800_000_000);
		$this->mapper->insert($newer);

		$artists = $this->mapper->listGroupedArtists(self::USER);

		$this->assertSame(2, $artists[0]['trackCount']);
		$this->assertSame(1_800_000_000, $artists[0]['added']);
	}

	public function testGenresAreSplitCountedAndCarryACover(): void {
		$this->mapper->insert($this->genreTrack('a', 'Hip Hop/Rap'));
		$this->mapper->insert($this->genreTrack('b', 'Hip Hop/Rap; Horrorcore'));
		$this->mapper->insert($this->genreTrack('c', 'Jazz', withArt: false));
		$this->mapper->insert($this->genreTrack('d', null));

		$genres = $this->mapper->listGenres(self::USER);

		$this->assertSame(['Hip Hop/Rap', 'Horrorcore', 'Jazz'], array_column($genres, 'name'));
		$this->assertSame([2, 1, 1], array_column($genres, 'trackCount'));
		$this->assertStringContainsString('/art?v=', (string)$genres[0]['cover']);
		$this->assertNull($genres[2]['cover']);
	}

	public function testFindByGenreMatchesWholeGenresOnly(): void {
		$this->mapper->insert($this->genreTrack('a', 'Hip Hop/Rap'));
		$this->mapper->insert($this->genreTrack('b', 'Hip Hop/Rap; Horrorcore'));
		$this->mapper->insert($this->genreTrack('c', 'Hip Hop'));

		$paths = fn (array $tracks) => array_map(fn (Track $t) => basename($t->getPath()), $tracks);

		$this->assertSame(['a.mp3', 'b.mp3'], $paths($this->mapper->findByGenre(self::USER, 'Hip Hop/Rap')));
		$this->assertSame(['b.mp3'], $paths($this->mapper->findByGenre(self::USER, 'horrorcore')));
		$this->assertSame(['c.mp3'], $paths($this->mapper->findByGenre(self::USER, 'Hip Hop')));
	}

	private function genreTrack(string $name, ?string $genre, bool $withArt = true): Track {
		$track = $this->track('/' . self::USER . "/files/Music/$name.mp3");
		$track->setGenre($genre);
		if (!$withArt) {
			$track->setAlbumArt(null);
		}
		return $track;
	}

	public function testDeleteMissingRemovesOnlyUnseenTracks(): void {
		$kept = $this->mapper->insert($this->track('/' . self::USER . '/files/Music/kept.mp3'));
		$this->mapper->insert($this->track('/' . self::USER . '/files/Music/deleted.mp3'));

		$removed = $this->mapper->deleteMissing(self::USER, [$kept->getPath()]);

		$this->assertSame(1, $removed);
		$paths = array_map(fn (Track $t) => $t->getPath(), $this->mapper->findByUserId(self::USER));
		$this->assertSame([$kept->getPath()], $paths);
	}

	public function testDeleteMissingWithNothingSeenEmptiesTheLibrary(): void {
		$this->mapper->insert($this->track('/' . self::USER . '/files/Music/a.mp3'));
		$this->mapper->insert($this->track('/' . self::USER . '/files/Music/b.mp3'));

		$this->assertSame(2, $this->mapper->deleteMissing(self::USER, []));
		$this->assertSame([], $this->mapper->findByUserId(self::USER));
	}

	public function testDeleteMissingLeavesOtherUsersAlone(): void {
		$other = $this->track('/' . self::OTHER_USER . '/files/Music/a.mp3');
		$other->setUserId(self::OTHER_USER);
		$this->mapper->insert($other);

		$this->mapper->deleteMissing(self::USER, []);

		$this->assertCount(1, $this->mapper->findByUserId(self::OTHER_USER));
	}

	public function testDeleteMissingHandlesMoreRowsThanOneQueryChunk(): void {
		$seen = [];
		for ($i = 0; $i < 1100; $i++) {
			$path = '/' . self::USER . "/files/Music/$i.mp3";
			$track = $this->track($path);
			$track->setAlbumArt(null);
			$this->mapper->insert($track);
			if ($i % 2 === 0) {
				$seen[] = $path;
			}
		}

		$this->assertSame(550, $this->mapper->deleteMissing(self::USER, $seen));
		$this->assertCount(550, $this->mapper->findByUserId(self::USER));
	}

	public function testAlbumTracksComeInDiscThenTrackOrder(): void {
		// [title, disc, track], inserted out of order
		$rows = [['D2T1', 2, 1], ['Untagged', null, null], ['D1T2', 1, 2], ['NoDiscT1', null, 1], ['D1T10', 1, 10], ['D2T2', 2, 2]];
		foreach ($rows as [$title, $disc, $number]) {
			$track = $this->track('/' . self::USER . '/files/Music/' . $title . '.mp3');
			$track->setTitle($title);
			$track->setDiscNumber($disc);
			$track->setTrackNumber($number);
			$this->mapper->insert($track);
		}

		$titles = array_map(fn (Track $t) => $t->getTitle(), $this->mapper->findByAlbum(self::USER, 'Test Artist', 'Test Album'));

		// A track with no disc counts as disc 1; tracks with no number end their disc
		$this->assertSame(['NoDiscT1', 'D1T2', 'D1T10', 'Untagged', 'D2T1', 'D2T2'], $titles);
	}

	private function track(string $path): Track {
		$track = new Track();
		$track->setUserId(self::USER);
		$track->setPath($path);
		$track->setMtime(1_700_000_000);
		$track->setTitle('Song');
		$track->setArtist('Test Artist');
		$track->setAlbumArtist('Test Artist');
		$track->setAlbum('Test Album');
		$track->setAlbumArt(self::ART);
		return $track;
	}

	private function deleteTestRows(): void {
		$qb = Server::get(IDBConnection::class)->getQueryBuilder();
		$qb->delete('jukebox_music')
			->where($qb->expr()->in('user_id', $qb->createNamedParameter([self::USER, self::OTHER_USER], IQueryBuilder::PARAM_STR_ARRAY)))
			->executeStatement();
	}
}
