<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Cron;

use OCA\Jukebox\Cron\FetchPodcastEpisodesTask;
use OCA\Jukebox\Db\PodcastSubscription;
use OCA\Jukebox\Db\PodcastSubscriptionMapper;
use OCA\Jukebox\Service\PodcastEpisodeWriterService;
use OCA\Jukebox\Service\PodcastFeedParserService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class FetchPodcastEpisodesTaskTest extends TestCase {
	public function testTheParsedEpisodesAreStoredForEachSubscription(): void {
		$sub = new PodcastSubscription();
		$sub->setId(3);
		$sub->setUserId('alice');
		$sub->setUrl('https://example.com/feed.xml');

		$episodes = [[
			'guid' => 'ep-1',
			'title' => 'Episode 1',
			'pubDate' => new \DateTimeImmutable('2026-12-01'),
			'duration' => 1800,
			'mediaUrl' => 'https://example.com/1.mp3',
			'description' => null,
		]];

		$subs = $this->createMock(PodcastSubscriptionMapper::class);
		$subs->method('findAllSubscribed')->willReturn([$sub]);
		$parser = $this->createMock(PodcastFeedParserService::class);
		$parser->method('parseEpisodes')->with('https://example.com/feed.xml')->willReturn($episodes);
		$writer = $this->createMock(PodcastEpisodeWriterService::class);
		// The list the parser returns, exactly: a shape mismatch here fails instead of hiding in a log line
		$writer->expects($this->once())->method('storeEpisodes')->with('alice', $sub, $episodes)->willReturn([]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$task = new FetchPodcastEpisodesTask($this->createMock(ITimeFactory::class), $logger, $subs, $parser, $writer);
		(new \ReflectionMethod($task, 'run'))->invoke($task, null);
	}
}
