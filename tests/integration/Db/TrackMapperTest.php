<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Integration\Db;

use OCA\Jukebox\Db\Track;
use OCA\Jukebox\Db\TrackMapper;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

/**
 * Runs against the server's real database, so it covers each driver's blob
 * handling (PostgreSQL returns bytea columns as streams).
 */
class TrackMapperTest extends TestCase {
	private const USER = 'jukebox-test-user';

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
		$this->assertSame('data:image/jpeg;base64,' . base64_encode(self::ART), $loaded->getAlbumArtBase64());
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
		$this->assertSame('data:image/jpeg;base64,' . base64_encode(self::ART), $artists[0]['cover']);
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
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter(self::USER)))
			->executeStatement();
	}
}
