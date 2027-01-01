<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Integration\Service;

use OCA\Jukebox\Db\BookChapterMapper;
use OCA\Jukebox\Db\BookListenedMapper;
use OCA\Jukebox\Db\BookProgressMapper;
use OCA\Jukebox\Db\JukeboxEntityMapper;
use OCA\Jukebox\Db\PlaylistItem;
use OCA\Jukebox\Db\PlaylistItemMapper;
use OCA\Jukebox\Db\PodcastEpisodePlayMapper;
use OCA\Jukebox\Db\RadioStation;
use OCA\Jukebox\Db\RadioStationMapper;
use OCA\Jukebox\Service\NextEpisodePicker;
use OCA\Jukebox\Service\PlaylistService;
use OCA\Jukebox\Service\RadioBrowser;
use OCP\IDBConnection;
use OCP\IURLGenerator;
use OCP\Server;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PlaylistServiceRadioTest extends TestCase {
	private const USER = 'jukebox-test-user';
	private const SAVED = '11111111-aaaa-4aaa-8aaa-000000000001';
	private const LISTED = '11111111-aaaa-4aaa-8aaa-000000000002';
	private const GONE = '11111111-aaaa-4aaa-8aaa-000000000003';
	private const NEVER_KNOWN = '11111111-aaaa-4aaa-8aaa-000000000004';

	private RadioStationMapper $stations;
	private RadioBrowser&MockObject $radioBrowser;
	private PlaylistService $service;

	protected function setUp(): void {
		parent::setUp();
		$this->stations = Server::get(RadioStationMapper::class);
		$this->radioBrowser = $this->createMock(RadioBrowser::class);
		$this->service = new PlaylistService(
			Server::get(IDBConnection::class),
			Server::get(PodcastEpisodePlayMapper::class),
			Server::get(NextEpisodePicker::class),
			Server::get(PlaylistItemMapper::class),
			Server::get(BookChapterMapper::class),
			Server::get(BookListenedMapper::class),
			Server::get(BookProgressMapper::class),
			Server::get(JukeboxEntityMapper::class),
			Server::get(IURLGenerator::class),
			$this->radioBrowser,
		);
		$this->cleanUp();
	}

	protected function tearDown(): void {
		$this->cleanUp();
		parent::tearDown();
	}

	public function testStationsComeFromSavedOnesThenRadioBrowserThenAsTheyWereAdded(): void {
		$this->stations->insert($this->station(self::SAVED, 'Saved FM', self::USER));
		$this->radioBrowser->expects($this->once())->method('stations')
			->with([self::LISTED, self::GONE, self::NEVER_KNOWN])
			->willReturn([self::LISTED => $this->station(self::LISTED, 'Listed FM'), self::GONE => null, self::NEVER_KNOWN => null]);

		$resolved = $this->service->resolve(self::USER, [
			$this->item(self::SAVED),
			$this->item(self::LISTED),
			$this->item(self::GONE, ['name' => 'Gone FM', 'streamUrl' => 'https://stream.example/gone']),
			$this->item(self::NEVER_KNOWN),
		]);

		$this->assertSame(['Saved FM', 'Listed FM', 'Gone FM'], array_map(fn (array $i) => $i['media']['name'], $resolved));
		$this->assertIsInt($resolved[0]['media']['id']);
		$this->assertNull($resolved[1]['media']['id']);
		$this->assertArrayNotHasKey('unavailable', $resolved[1]['media']);
		$this->assertTrue($resolved[2]['media']['unavailable']);
		$this->assertSame(self::GONE, $resolved[2]['media']['remoteUuid']);
	}

	public function testFindsAStationRadioBrowserListsButNotOneItDoesnt(): void {
		$this->radioBrowser->method('stations')->willReturnCallback(fn (array $uuids) => [
			$uuids[0] => $uuids[0] === self::LISTED ? $this->station(self::LISTED, 'Listed FM') : null,
		]);

		$this->assertSame('Listed FM', $this->service->find(self::USER, 'radio', self::LISTED)['name'] ?? null);
		$this->assertNull($this->service->find(self::USER, 'radio', self::GONE));
	}

	private function station(string $uuid, string $name, ?string $userId = null): RadioStation {
		$station = new RadioStation();
		$station->setRemoteUuid($uuid);
		$station->setName($name);
		$station->setStreamUrl('https://stream.example/' . $uuid);
		if ($userId !== null) {
			$station->setUserId($userId);
		}
		$station->setLastUpdated(1);
		return $station;
	}

	/**
	 * @param array<string, mixed>|null $data
	 */
	private function item(string $uuid, ?array $data = null): PlaylistItem {
		$item = new PlaylistItem();
		$item->setId(crc32($uuid));
		$item->setMediaType('radio');
		$item->setMediaId($uuid);
		$item->setMediaData($data !== null ? json_encode($data) : null);
		return $item;
	}

	private function cleanUp(): void {
		foreach ($this->stations->findByUserId(self::USER) as $station) {
			$this->stations->delete($station);
		}
	}
}
