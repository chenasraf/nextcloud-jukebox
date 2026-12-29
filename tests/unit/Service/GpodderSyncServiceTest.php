<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Db\GpodderPodcastEpisodeAction;
use OCA\Jukebox\Db\GpodderPodcastEpisodeActionMapper;
use OCA\Jukebox\Db\GpodderPodcastSubscription;
use OCA\Jukebox\Db\GpodderPodcastSubscriptionMapper;
use OCA\Jukebox\Db\PodcastEpisode;
use OCA\Jukebox\Db\PodcastEpisodeMapper;
use OCA\Jukebox\Db\PodcastEpisodePlay;
use OCA\Jukebox\Db\PodcastEpisodePlayMapper;
use OCA\Jukebox\Db\PodcastSubscription;
use OCA\Jukebox\Db\PodcastSubscriptionMapper;
use OCA\Jukebox\Service\GpodderSyncService;
use OCA\Jukebox\Service\PodcastEpisodeWriterService;
use OCA\Jukebox\Service\PodcastFeedParserService;
use OCA\Jukebox\Service\PodcastSubscriptionWriterService;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class GpodderSyncServiceTest extends TestCase {
	private const USER = 'alice';
	private const FEED = 'https://example.com/feed.xml';

	/** @var array<string, string> */
	private array $prefs = [];
	/** @var list<PodcastSubscription> */
	private array $jukeboxSubs = [];
	/** @var list<PodcastEpisodePlay> */
	private array $plays = [];

	private GpodderPodcastSubscriptionMapper&MockObject $gpSubs;
	private GpodderPodcastEpisodeActionMapper&MockObject $gpActions;
	private PodcastSubscriptionMapper&MockObject $subs;
	private PodcastEpisodeMapper&MockObject $episodes;
	private PodcastEpisodePlayMapper&MockObject $playMapper;
	private PodcastSubscriptionWriterService&MockObject $subWriter;
	private PodcastEpisodeWriterService&MockObject $epWriter;
	private LoggerInterface&MockObject $logger;
	private IAppManager&MockObject $appManager;
	private bool $gpodderEnabled = true;
	private PodcastFeedParserService&MockObject $parser;
	private IConfig&MockObject $config;

	protected function setUp(): void {
		parent::setUp();
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			fn (string $uid, string $app, string $key, string $default = '') => $this->prefs[$key] ?? $default,
		);
		$config->method('setUserValue')->willReturnCallback(function (string $uid, string $app, string $key, string $value): void {
			$this->prefs[$key] = $value;
		});

		$this->gpSubs = $this->createMock(GpodderPodcastSubscriptionMapper::class);
		$this->gpActions = $this->createMock(GpodderPodcastEpisodeActionMapper::class);
		$this->gpActions->method('findSince')->willReturn([]);

		$this->subs = $this->createMock(PodcastSubscriptionMapper::class);
		$this->subs->method('findAll')->willReturnCallback(fn () => $this->jukeboxSubs);
		$this->subs->method('findByUrl')->willReturnCallback(function (string $uid, string $url) {
			foreach ($this->jukeboxSubs as $sub) {
				if ($sub->getUrl() === $url) {
					return $sub;
				}
			}
			return null;
		});
		$this->subs->method('findByGpodderId')->willReturnCallback(function (string $uid, int $gpodderId) {
			foreach ($this->jukeboxSubs as $sub) {
				if ($sub->getSubscriptionId() === $gpodderId) {
					return $sub;
				}
			}
			throw new DoesNotExistException('none');
		});
		$this->subs->method('insert')->willReturnCallback(function (PodcastSubscription $sub) {
			$sub->setId(count($this->jukeboxSubs) + 100);
			$this->jukeboxSubs[] = $sub;
			return $sub;
		});
		$this->subs->method('update')->willReturnArgument(0);

		$this->episodes = $this->createMock(PodcastEpisodeMapper::class);
		$this->playMapper = $this->createMock(PodcastEpisodePlayMapper::class);
		$this->playMapper->method('insert')->willReturnCallback(function (PodcastEpisodePlay $play) {
			$this->plays[] = $play;
			return $play;
		});
		$this->playMapper->method('findGpodderExistingMatch')->willReturnCallback(function (string $uid, string $guid, int $timestamp) {
			foreach ($this->plays as $play) {
				if ($play->getEpisodeGuid() === $guid && $play->getTimestamp() === $timestamp) {
					return $play;
				}
			}
			return null;
		});

		$this->subWriter = $this->createMock(PodcastSubscriptionWriterService::class);
		$this->epWriter = $this->createMock(PodcastEpisodeWriterService::class);
		$parser = $this->createMock(PodcastFeedParserService::class);
		$parser->method('parseEpisodes')->willReturn([]);
		$this->parser = $parser;
		$this->config = $config;
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->appManager = $this->createMock(IAppManager::class);
		$this->appManager->method('isEnabledForUser')->willReturnCallback(fn () => $this->gpodderEnabled);
	}

	public function testASubscriptionFromThePhoneIsCreatedAndLinked(): void {
		$this->gpSubs->method('findChangedSince')->willReturn([$this->gpSub(7, self::FEED, true, '2026-12-01 10:00:00')]);
		$this->subWriter->expects($this->once())->method('fetchSubscriptionMetadata');

		$result = $this->service()->syncUser(self::USER);

		$this->assertSame(1, $result->subscriptionsChanged);
		$this->assertCount(1, $this->jukeboxSubs);
		$this->assertSame(7, $this->jukeboxSubs[0]->getSubscriptionId());
		$this->assertTrue($this->jukeboxSubs[0]->getSubscribed());
		$this->assertSame('2026-12-01 10:00:00', $this->prefs[GpodderSyncService::SUBSCRIPTIONS_MARKER]);
	}

	public function testEveryNewSubscriptionExistsBeforeAnyFeedIsFetched(): void {
		$this->gpSubs->method('findChangedSince')->willReturn([
			$this->gpSub(7, self::FEED, true, '2026-12-01 10:00:00'),
			$this->gpSub(8, 'https://example.com/other.xml', true, '2026-12-01 10:00:01'),
		]);
		$countsAtFetch = [];
		$this->subWriter->method('fetchSubscriptionMetadata')->willReturnCallback(function () use (&$countsAtFetch): void {
			$countsAtFetch[] = count($this->jukeboxSubs);
		});

		$this->service()->syncUser(self::USER);

		$this->assertSame([2, 2], $countsAtFetch);
	}

	public function testAFeedThatCantBeReadDuringImportSaysWhy(): void {
		$this->gpSubs->method('findChangedSince')->willReturn([$this->gpSub(7, self::FEED, true, '2026-12-01 10:00:00')]);
		$this->subWriter->method('fetchSubscriptionMetadata')->willThrowException(new \RuntimeException('Connection timed out'));

		$this->service()->syncUser(self::USER);

		$this->assertSame('Connection timed out', $this->jukeboxSubs[0]->getLastFetchError());
		$this->assertNotNull($this->jukeboxSubs[0]->getLastFetchedAt());
	}

	public function testAnExistingJukeboxSubscriptionWithTheSameUrlIsLinkedNotDuplicated(): void {
		$this->jukeboxSubs[] = $this->jukeboxSub(1, self::FEED, gpodderId: null);
		$this->gpSubs->method('findChangedSince')->willReturn([$this->gpSub(7, self::FEED, true, '2026-12-01 10:00:00')]);
		$this->subWriter->expects($this->never())->method('fetchSubscriptionMetadata');

		$this->service()->syncUser(self::USER);

		$this->assertCount(1, $this->jukeboxSubs);
		$this->assertSame(7, $this->jukeboxSubs[0]->getSubscriptionId());
	}

	public function testUnsubscribingOnThePhoneUnsubscribesInJukebox(): void {
		$this->jukeboxSubs[] = $this->jukeboxSub(1, self::FEED, gpodderId: 7);
		$this->gpSubs->method('findChangedSince')->willReturn([$this->gpSub(7, self::FEED, false, '2026-12-02 10:00:00')]);

		$result = $this->service()->syncUser(self::USER);

		$this->assertSame(1, $result->subscriptionsChanged);
		$this->assertFalse($this->jukeboxSubs[0]->getSubscribed());
	}

	public function testOnlyChangesSinceTheMarkerAreRead(): void {
		$this->prefs[GpodderSyncService::SUBSCRIPTIONS_MARKER] = '2026-12-01 10:00:00';
		$this->prefs[GpodderSyncService::ACTIONS_MARKER] = '500';
		$this->gpSubs->expects($this->once())->method('findChangedSince')->with(self::USER, '2026-12-01 10:00:00')->willReturn([]);
		$this->gpActions = $this->createMock(GpodderPodcastEpisodeActionMapper::class);

		$this->service()->syncUser(self::USER);
	}

	public function testAFullSyncIgnoresTheMarkers(): void {
		$this->prefs[GpodderSyncService::SUBSCRIPTIONS_MARKER] = '2026-12-01 10:00:00';
		$this->gpSubs->expects($this->once())->method('findChangedSince')->with(self::USER, null)->willReturn([]);

		$this->service()->syncUser(self::USER, full: true);
	}

	public function testABrokenGpodderTableIsLoggedAndLeavesTheMarkerAlone(): void {
		$this->prefs[GpodderSyncService::SUBSCRIPTIONS_MARKER] = '2026-12-01 10:00:00';
		$this->gpSubs->method('findChangedSince')->willThrowException(new \RuntimeException('no such table'));
		$this->logger->expects($this->atLeastOnce())->method('error');

		$result = $this->service()->syncUser(self::USER);

		$this->assertSame(0, $result->subscriptionsChanged);
		$this->assertSame('2026-12-01 10:00:00', $this->prefs[GpodderSyncService::SUBSCRIPTIONS_MARKER]);
	}

	public function testListeningProgressIsImportedOnceByGuid(): void {
		$this->jukeboxSubs[] = $this->jukeboxSub(1, self::FEED, gpodderId: 7);
		$episode = $this->episode(11, 'guid-1');
		$this->episodes->method('findByGuidOrMediaUrl')->willReturn($episode);
		$this->gpSubs->method('findChangedSince')->willReturn([]);
		$this->useActions([$this->action('guid-1', 'https://example.com/1.mp3', 600, 1000)]);

		$first = $this->service()->syncUser(self::USER);
		$second = $this->service()->syncUser(self::USER);

		$this->assertSame(1, $first->actionsImported);
		$this->assertSame(0, $second->actionsImported);
		$this->assertCount(1, $this->plays);
		$this->assertSame(600, $this->plays[0]->getPosition());
		$this->assertSame(11, $this->plays[0]->getEpisodeId());
		$this->assertSame('guid-1', $this->plays[0]->getEpisodeGuid());
		$this->assertSame('1000', $this->prefs[GpodderSyncService::ACTIONS_MARKER]);
	}

	public function testAnActionWithoutGuidIsMatchedByMediaUrl(): void {
		$this->jukeboxSubs[] = $this->jukeboxSub(1, self::FEED, gpodderId: 7);
		$this->episodes->expects($this->atLeastOnce())->method('findByGuidOrMediaUrl')
			->with(self::USER, null, 'https://example.com/1.mp3')
			->willReturn($this->episode(11, 'jukebox-guid'));
		$this->gpSubs->method('findChangedSince')->willReturn([]);
		$this->useActions([$this->action(null, 'https://example.com/1.mp3', 600, 1000)]);

		$this->service()->syncUser(self::USER);

		$this->assertSame('jukebox-guid', $this->plays[0]->getEpisodeGuid());
	}

	public function testProgressForAPodcastWhoseEpisodesArentFetchedYetWaits(): void {
		$this->jukeboxSubs[] = $this->jukeboxSub(1, self::FEED, gpodderId: 7);
		$this->jukeboxSubs[] = $this->jukeboxSub(2, 'https://other.example/feed', gpodderId: 8);
		$this->episodes->method('findByGuidOrMediaUrl')->willReturnCallback(
			fn (string $uid, ?string $guid) => $guid === 'other-1' ? $this->episode(21, 'other-1') : null,
		);
		$this->episodes->method('hasEpisodes')->willReturnCallback(fn (string $uid, int $subId) => $subId === 2);
		$this->gpSubs->method('findChangedSince')->willReturn([]);
		$this->useActions([
			$this->action('guid-1', 'https://example.com/1.mp3', 600, 1000),
			$this->action('other-1', 'https://other.example/1.mp3', 60, 2000, podcast: 'https://other.example/feed'),
		]);

		$result = $this->service()->syncUser(self::USER);

		$this->assertSame(1, $result->actionsImported);
		$this->assertSame(1, $result->actionsDeferred);
		// The marker stays before the waiting action, so the next run tries it again
		$this->assertArrayNotHasKey(GpodderSyncService::ACTIONS_MARKER, $this->prefs);
	}

	public function testProgressForAPodcastNotInJukeboxIsSkipped(): void {
		$this->gpSubs->method('findChangedSince')->willReturn([]);
		$this->useActions([$this->action('guid-1', 'https://example.com/1.mp3', 600, 1000, podcast: 'https://unknown.example/feed')]);

		$result = $this->service()->syncUser(self::USER);

		$this->assertSame(0, $result->actionsImported);
		$this->assertSame(0, $result->actionsDeferred);
		$this->assertSame('1000', $this->prefs[GpodderSyncService::ACTIONS_MARKER]);
	}

	public function testSubscribingInJukeboxWritesTheGpodderRowAndLinksIt(): void {
		$sub = $this->jukeboxSub(1, self::FEED, gpodderId: null);
		$sub->setGpodderSyncedAt(null);
		// 1_800_000_000 is 2027-01-15 08:00:00 UTC
		$this->gpSubs->expects($this->once())->method('upsert')->with(self::USER, self::FEED, true, '2027-01-15 08:00:00')->willReturn(42);
		$this->subs->expects($this->once())->method('update');

		$this->service()->pushSubscription($sub);

		$this->assertSame(42, $sub->getSubscriptionId());
		$this->assertSame(1_800_000_000, $sub->getGpodderSyncedAt());
	}

	public function testUnsubscribingAFeedGpodderNeverHadWritesNothingThere(): void {
		$sub = $this->jukeboxSub(1, self::FEED, gpodderId: null);
		$sub->setSubscribed(false);
		$this->gpSubs->method('hasUrl')->willReturn(false);
		$this->gpSubs->expects($this->never())->method('upsert');

		$this->service()->pushSubscription($sub);

		$this->assertSame(1_800_000_000, $sub->getGpodderSyncedAt());
	}

	public function testUnsubscribingAFeedGpodderHasMarksItRemovedThere(): void {
		$sub = $this->jukeboxSub(1, self::FEED, gpodderId: 7);
		$sub->setSubscribed(false);
		$this->gpSubs->method('hasUrl')->willReturn(true);
		$this->gpSubs->expects($this->once())->method('upsert')->with(self::USER, self::FEED, false, $this->anything())->willReturn(7);

		$this->service()->pushSubscription($sub);
	}

	public function testNothingIsSentWhenGpodderSyncIsOff(): void {
		$this->gpodderEnabled = false;
		$sub = $this->jukeboxSub(1, self::FEED, gpodderId: null);
		$this->gpSubs->expects($this->never())->method('upsert');
		$this->subs->expects($this->never())->method('update');

		$this->service()->pushSubscription($sub);

		$this->assertNull($sub->getGpodderSyncedAt());
	}

	public function testUnsentSubscriptionsGoOutOnSyncAndFailuresWaitForTheNextRun(): void {
		$failing = $this->jukeboxSub(1, 'https://broken.example/feed', gpodderId: null);
		$working = $this->jukeboxSub(2, self::FEED, gpodderId: null);
		$this->subs->method('findGpodderUnsent')->willReturn([$failing, $working]);
		$this->gpSubs->method('upsert')->willReturnCallback(function (string $uid, string $url) {
			if ($url === 'https://broken.example/feed') {
				throw new \RuntimeException('no such table');
			}
			return 9;
		});
		$this->gpSubs->method('findChangedSince')->willReturn([]);
		$this->logger->expects($this->atLeastOnce())->method('error');

		$result = $this->service()->syncUser(self::USER);

		$this->assertSame(1, $result->subscriptionsSent);
		$this->assertNull($failing->getGpodderSyncedAt());
		$this->assertSame(1_800_000_000, $working->getGpodderSyncedAt());
	}

	public function testAPauseInJukeboxIsSentAsAPlayActionAndMarkedSent(): void {
		$this->useEpisodeLookup();
		$play = $this->jukeboxPlay('pause', 720, 3600, 1_799_999_000);
		$this->gpActions->expects($this->once())->method('upsertAction')
			->with(self::USER, self::FEED, 'https://example.com/1.mp3', 'guid-1', 'play', -1, 720, 3600, 1_799_999_000);

		$this->assertTrue($this->service()->pushPlay($play));
		$this->assertSame(1_800_000_000, $play->getGpodderSyncedAt());
	}

	public function testAFinishedEpisodeIsSentAtItsFullLength(): void {
		$this->useEpisodeLookup();
		$this->gpActions->expects($this->once())->method('upsertAction')
			->with($this->anything(), $this->anything(), $this->anything(), $this->anything(), 'play', -1, 3600, 3600, $this->anything());

		$this->service()->pushPlay($this->jukeboxPlay('complete', 3590, 3600, 1_799_999_000));
	}

	public function testPlayUpdatesAreHeldBackRightAfterOneWasSentButPausesAreNot(): void {
		$this->useEpisodeLookup();
		$this->playMapper->method('wasSentToGpodderSince')->willReturn(true);
		$this->gpActions->expects($this->once())->method('upsertAction');

		$this->assertFalse($this->service()->pushPlay($this->jukeboxPlay('play', 100, 3600, 1_799_999_990)));
		$this->assertTrue($this->service()->pushPlay($this->jukeboxPlay('pause', 130, 3600, 1_799_999_995)));
	}

	public function testProgressThatCameFromGpodderIsNeverSentBack(): void {
		$play = $this->jukeboxPlay('play', 100, 3600, 1_799_999_990);
		$play->setDevice('gpodder');
		$this->gpActions->expects($this->never())->method('upsertAction');

		$this->assertFalse($this->service()->pushPlay($play));
	}

	public function testOnSyncOnlyTheLatestUnsentEventOfAnEpisodeIsSent(): void {
		$this->useEpisodeLookup();
		$latest = $this->jukeboxPlay('pause', 900, 3600, 1_799_999_900);
		$older = $this->jukeboxPlay('pause', 300, 3600, 1_799_999_000);
		$this->playMapper->method('findGpodderUnsent')->willReturn([$latest, $older]);
		$this->gpSubs->method('findChangedSince')->willReturn([]);
		$this->gpActions->expects($this->once())->method('upsertAction')
			->with($this->anything(), $this->anything(), $this->anything(), $this->anything(), 'play', -1, 900, 3600, 1_799_999_900);

		$result = $this->service()->syncUser(self::USER);

		$this->assertSame(1, $result->playsSent);
		$this->assertSame(1_800_000_000, $older->getGpodderSyncedAt());
	}

	public function testAHeldBackEventIsNotSentOverNewerProgress(): void {
		$this->useEpisodeLookup();
		// A resume held back by the throttle, while the pause after it already went out
		$heldBack = $this->jukeboxPlay('resume', 1255, 3600, 1_799_999_000);
		$this->playMapper->method('findGpodderUnsent')->willReturn([$heldBack]);
		$this->playMapper->method('hasNewerSynced')->willReturn(true);
		$this->gpSubs->method('findChangedSince')->willReturn([]);
		$this->gpActions->expects($this->never())->method('upsertAction');

		$result = $this->service()->syncUser(self::USER);

		$this->assertSame(0, $result->playsSent);
		$this->assertSame(1_800_000_000, $heldBack->getGpodderSyncedAt());
	}

	public function testAnEventThatCantBeSentWaitsForTheNextSync(): void {
		$this->useEpisodeLookup();
		$play = $this->jukeboxPlay('pause', 900, 3600, 1_799_999_900);
		$this->playMapper->method('findGpodderUnsent')->willReturn([$play]);
		$this->gpSubs->method('findChangedSince')->willReturn([]);
		$this->gpActions->method('upsertAction')->willThrowException(new \RuntimeException('no such table'));
		$this->logger->expects($this->atLeastOnce())->method('error');

		$result = $this->service()->syncUser(self::USER);

		$this->assertSame(0, $result->playsSent);
		$this->assertNull($play->getGpodderSyncedAt());
	}

	private function useEpisodeLookup(): void {
		$episode = $this->episode(11, 'guid-1');
		$episode->setSubscriptionId(1);
		$episode->setMediaUrl('https://example.com/1.mp3');
		$episode->setDuration(3600);
		$this->episodes->method('find')->willReturn($episode);
		$this->subs->method('find')->willReturn($this->jukeboxSub(1, self::FEED, gpodderId: 7));
	}

	private function jukeboxPlay(string $action, int $position, int $total, int $timestamp): PodcastEpisodePlay {
		$play = new PodcastEpisodePlay();
		$play->setUserId(self::USER);
		$play->setEpisodeId(11);
		$play->setEpisodeGuid('guid-1');
		$play->setAction($action);
		$play->setPosition($position);
		$play->setTotal($total);
		$play->setTimestamp($timestamp);
		$play->setDevice('web');
		return $play;
	}

	private function service(): GpodderSyncService {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1_800_000_000);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($this->createMock(IUser::class));
		return new GpodderSyncService(
			$this->logger,
			$this->appManager,
			$users,
			$this->config,
			$time,
			$this->subs,
			$this->episodes,
			$this->playMapper,
			$this->parser,
			$this->subWriter,
			$this->epWriter,
			$this->gpActions,
			$this->gpSubs,
		);
	}

	/**
	 * @param list<GpodderPodcastEpisodeAction> $actions
	 */
	private function useActions(array $actions): void {
		$this->gpActions = $this->createMock(GpodderPodcastEpisodeActionMapper::class);
		$this->gpActions->method('findSince')->willReturnCallback(
			fn (string $uid, int $since) => array_values(array_filter($actions, fn ($a) => $a->getTimestampEpoch() >= $since)),
		);
	}

	private function gpSub(int $id, string $url, bool $subscribed, string $updated): GpodderPodcastSubscription {
		$sub = new GpodderPodcastSubscription();
		$sub->setId($id);
		$sub->setUserId(self::USER);
		$sub->setUrl($url);
		$sub->setSubscribed($subscribed);
		$sub->setUpdated($updated);
		return $sub;
	}

	private function jukeboxSub(int $id, string $url, ?int $gpodderId): PodcastSubscription {
		$sub = new PodcastSubscription();
		$sub->setId($id);
		$sub->setUserId(self::USER);
		$sub->setUrl($url);
		$sub->setTitle('A podcast');
		$sub->setSubscriptionId($gpodderId);
		$sub->setSubscribed(true);
		return $sub;
	}

	private function episode(int $id, string $guid): PodcastEpisode {
		$episode = new PodcastEpisode();
		$episode->setId($id);
		$episode->setGuid($guid);
		return $episode;
	}

	private function action(?string $guid, string $mediaUrl, int $position, int $epoch, string $podcast = self::FEED): GpodderPodcastEpisodeAction {
		$action = new GpodderPodcastEpisodeAction();
		$action->setUserId(self::USER);
		$action->setPodcast($podcast);
		$action->setEpisode($mediaUrl);
		$action->setGuid($guid);
		$action->setAction('play');
		$action->setPosition($position);
		$action->setTotal(1000);
		$action->setTimestampEpoch($epoch);
		return $action;
	}
}
