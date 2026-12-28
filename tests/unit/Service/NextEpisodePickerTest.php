<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Db\PodcastEpisode;
use OCA\Jukebox\Db\PodcastEpisodePlay;
use OCA\Jukebox\Db\PodcastSubscription;
use OCA\Jukebox\Service\NextEpisodePicker;
use PHPUnit\Framework\TestCase;

class NextEpisodePickerTest extends TestCase {
	private NextEpisodePicker $picker;

	protected function setUp(): void {
		parent::setUp();
		$this->picker = new NextEpisodePicker();
	}

	public function testNewestFirstOffersTheNewestEpisode(): void {
		$next = $this->picker->pick($this->episodes(), [], PodcastSubscription::ORDER_NEWEST);

		$this->assertSame('ep3', $next?->getGuid());
	}

	public function testNewestFirstSkipsFinishedEpisodesFromTheTop(): void {
		$plays = ['ep3' => $this->play('ep3', 1000, 1000)];

		$this->assertSame('ep2', $this->picker->pick($this->episodes(), $plays, PodcastSubscription::ORDER_NEWEST)?->getGuid());
	}

	public function testNewestFirstOffersANewEpisodeAboveTheOneLastFinished(): void {
		// ep2 finished last week; ep3 arrived since and is above it
		$plays = ['ep2' => $this->play('ep2', 1000, 1000, timestamp: 2000)];

		$this->assertSame('ep3', $this->picker->pick($this->episodes(), $plays, PodcastSubscription::ORDER_NEWEST)?->getGuid());
	}

	public function testOldestFirstStartsAtTheFirstEpisode(): void {
		$this->assertSame('ep1', $this->picker->pick($this->episodes(), [], PodcastSubscription::ORDER_OLDEST)?->getGuid());
	}

	public function testOldestFirstContinuesAfterTheLastPlayedEpisode(): void {
		$plays = ['ep1' => $this->play('ep1', 1000, 1000)];

		$this->assertSame('ep2', $this->picker->pick($this->episodes(), $plays, PodcastSubscription::ORDER_OLDEST)?->getGuid());
	}

	public function testOldestFirstFollowsAManuallyStartedLaterEpisode(): void {
		// Finished ep1, then started and finished ep3 by hand: next is below ep3, not ep2
		$plays = [
			'ep1' => $this->play('ep1', 1000, 1000, timestamp: 100),
			'ep3' => $this->play('ep3', 1000, 1000, timestamp: 200),
		];

		$this->assertNull($this->picker->pick($this->episodes(), $plays, PodcastSubscription::ORDER_OLDEST));
	}

	public function testAnUnfinishedEpisodeComesFirstInEitherOrder(): void {
		$plays = [
			'ep1' => $this->play('ep1', 300, 1000, timestamp: 200),
			'ep2' => $this->play('ep2', 1000, 1000, timestamp: 100),
		];

		$this->assertSame('ep1', $this->picker->pick($this->episodes(), $plays, PodcastSubscription::ORDER_NEWEST)?->getGuid());
		$this->assertSame('ep1', $this->picker->pick($this->episodes(), $plays, PodcastSubscription::ORDER_OLDEST)?->getGuid());
	}

	public function testTheMostRecentlyPlayedUnfinishedEpisodeWins(): void {
		$plays = [
			'ep1' => $this->play('ep1', 300, 1000, timestamp: 100),
			'ep2' => $this->play('ep2', 300, 1000, timestamp: 300),
		];

		$this->assertSame('ep2', $this->picker->pick($this->episodes(), $plays, PodcastSubscription::ORDER_OLDEST)?->getGuid());
	}

	public function testNearlyFinishedCountsAsFinished(): void {
		$plays = ['ep3' => $this->play('ep3', 990, 1000)];

		$this->assertSame('ep2', $this->picker->pick($this->episodes(), $plays, PodcastSubscription::ORDER_NEWEST)?->getGuid());
	}

	public function testAnEpisodeMarkedUnplayedIsntWhereOldestFirstContinuesFrom(): void {
		// Finished ep1, then marked ep3 unplayed (position 0): next is ep2, not after ep3
		$plays = [
			'ep1' => $this->play('ep1', 1000, 1000, timestamp: 100),
			'ep3' => $this->play('ep3', 0, 1000, timestamp: 200),
		];

		$this->assertSame('ep2', $this->picker->pick($this->episodes(), $plays, PodcastSubscription::ORDER_OLDEST)?->getGuid());
	}

	public function testNothingLeftOffersNothing(): void {
		$plays = [];
		foreach (['ep1', 'ep2', 'ep3'] as $i => $guid) {
			$plays[$guid] = $this->play($guid, 1000, 1000, timestamp: $i);
		}

		$this->assertNull($this->picker->pick($this->episodes(), $plays, PodcastSubscription::ORDER_NEWEST));
	}

	/**
	 * @return list<PodcastEpisode> Deliberately out of date order
	 */
	private function episodes(): array {
		return [
			$this->episode('ep2', '2026-02-01'),
			$this->episode('ep3', '2026-03-01'),
			$this->episode('ep1', '2026-01-01'),
		];
	}

	private function episode(string $guid, string $date): PodcastEpisode {
		$episode = new PodcastEpisode();
		$episode->setGuid($guid);
		$episode->setTitle($guid);
		$episode->setDuration(1000);
		$episode->setPubDate(new \DateTime($date));
		return $episode;
	}

	private function play(string $guid, int $position, int $total, int $timestamp = 100): PodcastEpisodePlay {
		$play = new PodcastEpisodePlay();
		$play->setEpisodeGuid($guid);
		$play->setPosition($position);
		$play->setTotal($total);
		$play->setTimestamp($timestamp);
		return $play;
	}
}
