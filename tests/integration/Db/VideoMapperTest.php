<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Integration\Db;

use OCA\Jukebox\Db\Video;
use OCA\Jukebox\Db\VideoMapper;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

class VideoMapperTest extends TestCase {
	private const USER = 'jukebox-test-user';

	private VideoMapper $mapper;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = Server::get(VideoMapper::class);
		$this->deleteTestRows();
	}

	protected function tearDown(): void {
		$this->deleteTestRows();
		parent::tearDown();
	}

	public function testDeleteMissingRemovesOnlyUnseenVideos(): void {
		$kept = $this->mapper->insert($this->video('/' . self::USER . '/files/Videos/kept.mp4'));
		$this->mapper->insert($this->video('/' . self::USER . '/files/Videos/deleted.mp4'));

		$this->assertSame(1, $this->mapper->deleteMissing(self::USER, [$kept->getPath()]));

		$paths = array_map(fn (Video $v) => $v->getPath(), $this->mapper->findByUserId(self::USER));
		$this->assertSame([$kept->getPath()], $paths);
	}

	private function video(string $path): Video {
		$video = new Video();
		$video->setUserId(self::USER);
		$video->setPath($path);
		$video->setTitle(basename($path));
		$video->setMtime(1_700_000_000);
		$video->setRawData('{}');
		return $video;
	}

	private function deleteTestRows(): void {
		$qb = Server::get(IDBConnection::class)->getQueryBuilder();
		$qb->delete('jukebox_videos')
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter(self::USER)))
			->executeStatement();
	}
}
