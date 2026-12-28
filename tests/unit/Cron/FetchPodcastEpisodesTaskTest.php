<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Cron;

use OCA\Jukebox\Cron\FetchPodcastEpisodesTask;
use OCA\Jukebox\Db\PodcastSubscription;
use OCA\Jukebox\Db\PodcastSubscriptionMapper;
use OCA\Jukebox\Service\PodcastRefresher;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;

class FetchPodcastEpisodesTaskTest extends TestCase {
	public function testEverySubscribedFeedIsChecked(): void {
		$subs = [new PodcastSubscription(), new PodcastSubscription()];
		$mapper = $this->createMock(PodcastSubscriptionMapper::class);
		$mapper->method('findAllSubscribed')->willReturn($subs);
		$refresher = $this->createMock(PodcastRefresher::class);
		$refresher->expects($this->once())->method('refresh')->with($subs, false);

		$this->run_($mapper, $refresher, null);
	}

	public function testAJobForOneSubscriptionChecksThatOne(): void {
		$sub = new PodcastSubscription();
		$mapper = $this->createMock(PodcastSubscriptionMapper::class);
		$mapper->expects($this->once())->method('find')->with('alice', 3)->willReturn($sub);
		$refresher = $this->createMock(PodcastRefresher::class);
		$refresher->expects($this->once())->method('refresh')->with([$sub], false);

		$this->run_($mapper, $refresher, ['userId' => 'alice', 'subscriptionId' => 3]);
	}

	private function run_(PodcastSubscriptionMapper $mapper, PodcastRefresher $refresher, mixed $argument): void {
		$task = new FetchPodcastEpisodesTask($this->createMock(ITimeFactory::class), $mapper, $refresher);
		(new \ReflectionMethod($task, 'run'))->invoke($task, $argument);
	}
}
