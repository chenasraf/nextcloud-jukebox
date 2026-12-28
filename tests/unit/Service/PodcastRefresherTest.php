<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Db\PodcastEpisode;
use OCA\Jukebox\Db\PodcastEpisodeMapper;
use OCA\Jukebox\Db\PodcastSubscription;
use OCA\Jukebox\Db\PodcastSubscriptionMapper;
use OCA\Jukebox\Service\FeedFetchResult;
use OCA\Jukebox\Service\PodcastEpisodeWriterService;
use OCA\Jukebox\Service\PodcastFeedFetcher;
use OCA\Jukebox\Service\PodcastFeedParserService;
use OCA\Jukebox\Service\PodcastNotifications;
use OCA\Jukebox\Service\PodcastRefresher;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PodcastRefresherTest extends TestCase {
	private const NOW = 1_800_000_000;
	private const FEED = 'https://example.com/feed.xml';
	private const EPISODES = [[
		'guid' => 'ep-1',
		'title' => 'Episode 1',
		'pubDate' => null,
		'duration' => 1800,
		'mediaUrl' => 'https://example.com/1.mp3',
		'description' => null,
	]];

	private PodcastFeedFetcher&MockObject $fetcher;
	private PodcastFeedParserService&MockObject $parser;
	private PodcastEpisodeWriterService&MockObject $writer;
	private PodcastSubscriptionMapper&MockObject $subs;
	private PodcastEpisodeMapper&MockObject $episodes;
	private PodcastNotifications&MockObject $notifications;
	private PodcastRefresher $refresher;

	protected function setUp(): void {
		parent::setUp();
		$this->fetcher = $this->createMock(PodcastFeedFetcher::class);
		$this->parser = $this->createMock(PodcastFeedParserService::class);
		$this->parser->method('parseEpisodesFromXml')->willReturn(self::EPISODES);
		$this->writer = $this->createMock(PodcastEpisodeWriterService::class);
		$this->subs = $this->createMock(PodcastSubscriptionMapper::class);
		$this->subs->method('update')->willReturnArgument(0);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		$this->episodes = $this->createMock(PodcastEpisodeMapper::class);
		$this->notifications = $this->createMock(PodcastNotifications::class);
		$this->refresher = new PodcastRefresher(
			$this->fetcher, $this->parser, $this->writer, $this->subs, $time, $this->createMock(LoggerInterface::class),
			$this->episodes, $this->notifications,
		);
	}

	public function testAChangedFeedIsStoredWithItsValidators(): void {
		$sub = $this->sub(1, 'alice');
		$this->fetcher->expects($this->once())->method('fetch')->with(self::FEED, null, null, null)
			->willReturn(new FeedFetchResult(true, '<rss/>', '"v2"', 'Mon, 28 Dec 2026 10:00:00 GMT'));
		// The parser's list itself: a shape mismatch fails here instead of hiding in a log line
		$this->writer->expects($this->once())->method('storeEpisodes')->with('alice', $sub, self::EPISODES);

		$this->assertSame(1, $this->refresher->refresh([$sub]));
		$this->assertSame('"v2"', $sub->getEtag());
		$this->assertSame('Mon, 28 Dec 2026 10:00:00 GMT', $sub->getLastModified());
		$this->assertSame(self::NOW, $sub->getLastFetchedAt());
		$this->assertNull($sub->getLastFetchError());
	}

	public function testAnUnchangedFeedIsAskedConditionallyAndLeavesEpisodesAlone(): void {
		$sub = $this->sub(1, 'alice', lastFetched: self::NOW - 7200, etag: '"v1"', modified: 'Sun, 27 Dec 2026 10:00:00 GMT');
		$this->fetcher->expects($this->once())->method('fetch')->with(self::FEED, '"v1"', 'Sun, 27 Dec 2026 10:00:00 GMT', null)
			->willReturn(new FeedFetchResult(false, null, '"v1"', 'Sun, 27 Dec 2026 10:00:00 GMT'));
		$this->writer->expects($this->never())->method('storeEpisodes');

		$this->refresher->refresh([$sub]);

		$this->assertSame(self::NOW, $sub->getLastFetchedAt());
	}

	public function testAFeedSeveralPeopleFollowIsDownloadedOnce(): void {
		$alice = $this->sub(1, 'alice');
		$bob = $this->sub(2, 'bob');
		$this->fetcher->expects($this->once())->method('fetch')->willReturn(new FeedFetchResult(true, '<rss/>', null, null));
		$this->writer->expects($this->exactly(2))->method('storeEpisodes');

		$this->assertSame(1, $this->refresher->refresh([$alice, $bob]));
	}

	public function testAFeedCheckedWithinTheHourIsSkipped(): void {
		$this->fetcher->expects($this->never())->method('fetch');

		$this->assertSame(0, $this->refresher->refresh([$this->sub(1, 'alice', lastFetched: self::NOW - 600)]));
	}

	public function testForcingStillWaitsAMinuteBetweenChecks(): void {
		$this->fetcher->expects($this->once())->method('fetch')->willReturn(new FeedFetchResult(false, null, null, null));

		$this->assertSame(0, $this->refresher->refresh([$this->sub(1, 'alice', lastFetched: self::NOW - 30)], force: true));
		$this->assertSame(1, $this->refresher->refresh([$this->sub(2, 'alice', lastFetched: self::NOW - 600)], force: true));
	}

	public function testAFailingFeedKeepsItsEpisodesAndRecordsWhy(): void {
		$sub = $this->sub(1, 'alice', etag: '"v1"');
		$this->fetcher->method('fetch')->willThrowException(new \RuntimeException('cURL error 6: Could not resolve host'));
		$this->writer->expects($this->never())->method('storeEpisodes');

		$this->refresher->refresh([$sub]);

		$this->assertSame('cURL error 6: Could not resolve host', $sub->getLastFetchError());
		$this->assertSame('"v1"', $sub->getEtag());
		$this->assertSame(self::NOW, $sub->getLastFetchedAt());
	}

	public function testNewEpisodesFromARegularCheckAreAnnounced(): void {
		$this->fetcher->method('fetch')->willReturn(new FeedFetchResult(true, '<rss/>', null, null));
		$this->episodes->method('hasEpisodes')->willReturn(true);
		$new = new PodcastEpisode();
		$this->writer->method('storeEpisodes')->willReturnCallback(
			function (string $user, PodcastSubscription $sub, array $episodes, ?array &$added = null) use ($new): array {
				$added = [$new];
				return [$new];
			},
		);
		$sub = $this->sub(1, 'alice', self::NOW - 7200);

		$this->notifications->expects($this->once())->method('newEpisodes')->with($sub, [$new]);
		$this->refresher->refresh([$sub]);
	}

	public function testAPodcastsFirstCheckAnnouncesNothing(): void {
		$this->fetcher->method('fetch')->willReturn(new FeedFetchResult(true, '<rss/>', null, null));
		$this->episodes->method('hasEpisodes')->willReturn(false);
		$this->writer->method('storeEpisodes')->willReturnCallback(
			function (string $user, PodcastSubscription $sub, array $episodes, ?array &$added = null): array {
				$added = [new PodcastEpisode()];
				return $added;
			},
		);

		$this->notifications->expects($this->never())->method('newEpisodes');
		$this->refresher->refresh([$this->sub(1, 'alice')]);
	}

	private function sub(int $id, string $user, ?int $lastFetched = null, ?string $etag = null, ?string $modified = null): PodcastSubscription {
		$sub = new PodcastSubscription();
		$sub->setId($id);
		$sub->setUserId($user);
		$sub->setUrl(self::FEED);
		$sub->setLastFetchedAt($lastFetched);
		$sub->setEtag($etag);
		$sub->setLastModified($modified);
		return $sub;
	}
}
