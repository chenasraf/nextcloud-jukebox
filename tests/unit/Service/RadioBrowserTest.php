<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\RadioBrowser;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class RadioBrowserTest extends TestCase {
	private const UUID = '96062a7b-0601-11e8-ae97-52543be04c81';

	private IClient&MockObject $client;
	/** @var array<string, mixed> */
	private array $cached = [];
	private RadioBrowser $radioBrowser;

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

		$this->radioBrowser = new RadioBrowser($clientService, $cacheFactory, $this->createMock(LoggerInterface::class));
	}

	private function respond(string $body): void {
		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn($body);
		$this->client->expects($this->once())->method('get')
			->with($this->stringEndsWith('/stations/byuuid?uuids=' . self::UUID))
			->willReturn($response);
	}

	public function testToStationMapsRadioBrowserFields(): void {
		$station = RadioBrowser::toStation([
			'stationuuid' => self::UUID,
			'name' => 'BBC Radio 1',
			'url_resolved' => 'https://stream.example/radio1',
			'country' => 'The United Kingdom',
			'bitrate' => 128,
			'tags' => 'pop,chart',
		]);

		$this->assertNotNull($station);
		$this->assertNull($station->getId());
		$this->assertSame(self::UUID, $station->getRemoteUuid());
		$this->assertSame('BBC Radio 1', $station->getName());
		$this->assertSame('https://stream.example/radio1', $station->getStreamUrl());
		$this->assertSame('The United Kingdom', $station->getCountry());
		$this->assertSame(128, $station->getBitrate());
	}

	public function testByUrlFindsTheListedStation(): void {
		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn(json_encode([['stationuuid' => self::UUID, 'name' => 'Radio Paradise', 'url_resolved' => 'https://stream.example/rp']]));
		$this->client->expects($this->once())->method('get')
			->with($this->stringEndsWith('/stations/byurl?url=' . rawurlencode('https://stream.example/rp')))
			->willReturn($response);

		$this->assertSame('Radio Paradise', $this->radioBrowser->byUrl(' https://stream.example/rp ')?->getName());
	}

	public function testByUrlOfAnUnlistedStream(): void {
		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn('[]');
		$this->client->method('get')->willReturn($response);

		$this->assertNull($this->radioBrowser->byUrl('https://stream.example/mine'));
	}

	public function testToStationSkipsItemsWithoutUuid(): void {
		$this->assertNull(RadioBrowser::toStation(['name' => 'No id']));
		$this->assertNull(RadioBrowser::toStation(['stationuuid' => '']));
	}

	public function testStationIsLookedUpOnceThenCached(): void {
		$this->respond(json_encode([['stationuuid' => self::UUID, 'name' => 'Jazz FM', 'url_resolved' => 'https://stream.example/jazz']]));

		$first = $this->radioBrowser->station(self::UUID);
		$second = $this->radioBrowser->station(self::UUID);

		$this->assertSame('Jazz FM', $first?->getName());
		$this->assertSame('https://stream.example/jazz', $second?->getStreamUrl());
	}

	public function testUnknownStationIsRememberedAsMissing(): void {
		$this->respond('[]');

		$this->assertNull($this->radioBrowser->station(self::UUID));
		$this->assertNull($this->radioBrowser->station(self::UUID));
	}

	public function testUnreachableRadioBrowserIsNotCached(): void {
		$this->client->expects($this->exactly(2))->method('get')->willThrowException(new \RuntimeException('down'));

		$this->assertNull($this->radioBrowser->station(self::UUID));
		$this->assertNull($this->radioBrowser->station(self::UUID));
	}

	public function testStationsAreAskedForTogetherAndOnlyWhenNotCached(): void {
		$other = '11111111-2222-3333-4444-555555555555';
		$gone = '99999999-9999-9999-9999-999999999999';
		$this->cached['station-' . self::UUID] = ['stationuuid' => self::UUID, 'name' => 'Cached FM'];
		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn(json_encode([['stationuuid' => $other, 'name' => 'Other FM']]));
		$this->client->expects($this->once())->method('get')
			->with($this->stringEndsWith('/stations/byuuid?uuids=' . rawurlencode($other . ',' . $gone)))
			->willReturn($response);

		$found = $this->radioBrowser->stations([self::UUID, $other, $gone]);

		$this->assertSame('Cached FM', $found[self::UUID]?->getName());
		$this->assertSame('Other FM', $found[$other]?->getName());
		$this->assertArrayHasKey($gone, $found);
		$this->assertNull($found[$gone]);
	}

	public function testPopularListsAreCachedAndPrimeStationLookups(): void {
		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn(json_encode([['stationuuid' => self::UUID, 'name' => 'Top FM']]));
		$this->client->expects($this->once())->method('get')
			->with($this->logicalAnd($this->stringContains('order=clickcount'), $this->stringContains('countrycode=DE')))
			->willReturn($response);

		$this->assertSame('Top FM', $this->radioBrowser->popular('DE')[0]->getName());
		$this->assertSame('Top FM', $this->radioBrowser->popular('DE')[0]->getName());
		$this->assertSame('Top FM', $this->radioBrowser->station(self::UUID)?->getName());
	}

	public function testGenresAreSearchedAsExactLowercaseTags(): void {
		$this->client->expects($this->once())->method('get')
			->with($this->logicalAnd($this->stringContains('tag=hip+hop'), $this->stringContains('tagExact=true')))
			->willReturn($this->createConfiguredMock(IResponse::class, ['getBody' => '[]']));

		$this->assertSame([], $this->radioBrowser->byTag(' Hip Hop '));
	}

	public function testAFailedListIsNotCached(): void {
		$this->client->expects($this->exactly(2))->method('get')->willThrowException(new \RuntimeException('down'));

		foreach ([1, 2] as $_) {
			try {
				$this->radioBrowser->popular();
				$this->fail('expected the failure to surface');
			} catch (\RuntimeException) {
			}
		}
	}
}
