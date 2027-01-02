<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\PodcastDirectory;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PodcastDirectoryTest extends TestCase {
	private IClient&MockObject $client;
	/** @var array<string, mixed> */
	private array $cached = [];
	private PodcastDirectory $directory;

	protected function setUp(): void {
		$this->client = $this->createMock(IClient::class);
		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($this->client);

		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => $this->cached[$key] ?? null);
		$cache->method('set')->willReturnCallback(function (string $key, mixed $value): bool {
			$this->cached[$key] = $value;
			return true;
		});
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($cache);

		$this->directory = new PodcastDirectory($clientService, $cacheFactory);
	}

	private function response(mixed $json): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn(json_encode($json, JSON_THROW_ON_ERROR));
		return $response;
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function entry(int $id, string $name, ?string $feed): array {
		return [
			'collectionId' => $id,
			'collectionName' => $name,
			'artistName' => 'Nextcloud',
			'feedUrl' => $feed,
			'artworkUrl100' => 'https://img.example/' . $id . '.jpg',
			'artworkUrl600' => 'https://img.example/' . $id . '-600.jpg',
			'genres' => ['Technology', 'Podcasts'],
			'trackCount' => 38,
		];
	}

	public function testToPodcastMapsDirectoryFields(): void {
		$this->assertSame([
			'id' => 1,
			'title' => 'The Nextcloud Podcast',
			'author' => 'Nextcloud',
			'feed_url' => 'https://nextcloud.com/feed/mp3/',
			'image' => 'https://img.example/1.jpg',
			'genres' => ['Technology'],
			'episode_count' => 38,
		], PodcastDirectory::toPodcast(self::entry(1, 'The Nextcloud Podcast', 'https://nextcloud.com/feed/mp3/')));
	}

	public function testToPodcastSkipsEntriesWithoutAFeed(): void {
		$this->assertNull(PodcastDirectory::toPodcast(self::entry(1, 'Apple only', null)));
	}

	public function testSearchAsksThePodcastStoreAndCaches(): void {
		$this->client->expects($this->once())->method('get')
			->with($this->callback(function (string $url): bool {
				parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
				return str_starts_with($url, 'https://itunes.apple.com/search?')
					&& $query['term'] === 'nextcloud'
					&& $query['media'] === 'podcast'
					&& $query['country'] === 'DE'
					&& $query['genreId'] === '1318';
			}))
			->willReturn($this->response(['results' => [
				self::entry(1, 'The Nextcloud Podcast', 'https://nextcloud.com/feed/mp3/'),
				self::entry(2, 'Apple only', null),
			]]));

		$first = $this->directory->search(' nextcloud ', 1318, 'DE');
		$second = $this->directory->search('nextcloud', 1318, 'DE');

		$this->assertCount(1, $first);
		$this->assertSame('The Nextcloud Podcast', $first[0]['title']);
		$this->assertSame($first, $second);
	}

	public function testTopLooksUpChartFeedsInChartOrder(): void {
		$chart = ['feed' => ['entry' => [
			['id' => ['attributes' => ['im:id' => '20']]],
			['id' => ['attributes' => ['im:id' => '10']]],
			['id' => ['attributes' => ['im:id' => '30']]],
		]]];
		$this->client->expects($this->exactly(2))->method('get')
			->willReturnCallback(function (string $url) use ($chart): IResponse {
				if (str_contains($url, '/rss/toppodcasts/')) {
					$this->assertStringContainsString('/us/rss/toppodcasts/limit=50/genre=1318/json', $url);
					return $this->response($chart);
				}
				parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
				$this->assertSame('20,10,30', $query['id']);
				return $this->response(['results' => [
					self::entry(10, 'Ten', 'https://ten.example/feed'),
					self::entry(20, 'Twenty', 'https://twenty.example/feed'),
					self::entry(30, 'Thirty', null),
				]]);
			});

		$titles = array_column($this->directory->top(1318, 'US'), 'title');

		$this->assertSame(['Twenty', 'Ten'], $titles);
	}

	public function testTopOfAOneEntryChart(): void {
		$this->client->method('get')->willReturnCallback(fn (string $url): IResponse => str_contains($url, '/rss/')
			? $this->response(['feed' => ['entry' => ['id' => ['attributes' => ['im:id' => '10']]]]])
			: $this->response(['results' => [self::entry(10, 'Ten', 'https://ten.example/feed')]]));

		$this->assertSame(['Ten'], array_column($this->directory->top(), 'title'));
	}
}
