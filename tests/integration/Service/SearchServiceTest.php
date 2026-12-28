<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Integration\Service;

use OCA\Jukebox\Db\Track;
use OCA\Jukebox\Db\TrackMapper;
use OCA\Jukebox\Db\Video;
use OCA\Jukebox\Db\VideoMapper;
use OCA\Jukebox\Http\PathSlug;
use OCA\Jukebox\Service\SearchService;
use OCP\Server;
use PHPUnit\Framework\TestCase;

class SearchServiceTest extends TestCase {
	private const USER = 'jukebox-test-user';
	private const OTHER_USER = 'jukebox-test-other';

	private TrackMapper $tracks;
	private VideoMapper $videos;
	private SearchService $search;

	protected function setUp(): void {
		parent::setUp();
		$this->tracks = Server::get(TrackMapper::class);
		$this->videos = Server::get(VideoMapper::class);
		$this->search = Server::get(SearchService::class);
		$this->cleanUp();
	}

	protected function tearDown(): void {
		$this->cleanUp();
		parent::tearDown();
	}

	public function testFindsTracksAlbumsAndArtistsByName(): void {
		$this->tracks->insert($this->track('Zyxqwv Song', 'Zyxqwv Band', 'Zyxqwv Album'));

		$results = $this->search->search(self::USER, 'zyxqwv');
		$byType = [];
		foreach ($results as $result) {
			$byType[$result['type']][] = $result;
		}

		$this->assertSame('Zyxqwv Song', $byType['track'][0]['title']);
		$this->assertSame('Zyxqwv Band · Zyxqwv Album', $byType['track'][0]['subtitle']);
		$this->assertSame('/albums/' . PathSlug::encode('Zyxqwv Band') . '/' . PathSlug::encode('Zyxqwv Album'), $byType['album'][0]['path']);
		$this->assertSame('/artists/' . PathSlug::encode('Zyxqwv Band'), $byType['artist'][0]['path']);
	}

	public function testOnlySearchesTheUsersOwnMediaAndTheKindsAsked(): void {
		$this->tracks->insert($this->track('Zyxqwv Song', 'Someone', 'Something'));
		$video = new Video();
		$video->setUserId(self::USER);
		$video->setPath('/' . self::USER . '/files/Videos/zyxqwv-clip.mp4');
		$video->setTitle('Zyxqwv Clip');
		$video->setMtime(1);
		$this->videos->insert($video);

		$this->assertSame([], $this->search->search(self::OTHER_USER, 'zyxqwv'));
		$videosOnly = $this->search->search(self::USER, 'zyxqwv', ['video']);
		$this->assertSame(['video'], array_values(array_unique(array_column($videosOnly, 'type'))));
		$this->assertSame([], $this->search->search(self::USER, 'z'), 'one character is too short to search');
	}

	private function track(string $title, string $artist, string $album): Track {
		$track = new Track();
		$track->setUserId(self::USER);
		$track->setPath('/' . self::USER . '/files/Music/' . $title . '.mp3');
		$track->setTitle($title);
		$track->setArtist($artist);
		$track->setAlbum($album);
		$track->setMtime(1);
		return $track;
	}

	private function cleanUp(): void {
		$this->tracks->deleteMissing(self::USER, []);
		$this->videos->deleteMissing(self::USER, []);
	}
}
