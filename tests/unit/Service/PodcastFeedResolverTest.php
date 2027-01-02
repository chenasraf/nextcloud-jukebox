<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\FeedFetchResult;
use OCA\Jukebox\Service\PodcastDirectory;
use OCA\Jukebox\Service\PodcastFeedFetcher;
use OCA\Jukebox\Service\PodcastFeedResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PodcastFeedResolverTest extends TestCase {
	private PodcastDirectory&MockObject $directory;
	private PodcastFeedFetcher&MockObject $fetcher;
	private PodcastFeedResolver $resolver;

	protected function setUp(): void {
		$this->directory = $this->createMock(PodcastDirectory::class);
		$this->fetcher = $this->createMock(PodcastFeedFetcher::class);
		$this->resolver = new PodcastFeedResolver($this->directory, $this->fetcher);
	}

	/**
	 * @return array<string, array{string, ?int}>
	 */
	public static function links(): array {
		return [
			'apple podcasts' => ['https://podcasts.apple.com/us/podcast/the-nextcloud-podcast/id1578009599', 1578009599],
			'apple with episode' => ['https://podcasts.apple.com/il/podcast/x/id360084272?i=1000600000000', 360084272],
			'old itunes' => ['https://itunes.apple.com/us/podcast/id360084272', 360084272],
			'overcast' => ['https://overcast.fm/itunes360084272/the-joe-rogan-experience', 360084272],
			'overcast episode' => ['https://overcast.fm/+AbCdEf', null],
			'feed' => ['https://nextcloud.com/feed/mp3/', null],
			'lookalike host' => ['https://podcasts.apple.com.evil.example/id1', null],
		];
	}

	#[DataProvider('links')]
	public function testAppleId(string $url, ?int $expected): void {
		$this->assertSame($expected, PodcastFeedResolver::appleId($url));
	}

	public function testDirectoryLinkGivesItsFeed(): void {
		$this->directory->expects($this->once())->method('feedUrl')->with(1578009599)->willReturn('https://nextcloud.com/feed/mp3/');
		$this->fetcher->expects($this->never())->method('fetch');

		$this->assertSame(
			'https://nextcloud.com/feed/mp3/',
			$this->resolver->fromDirectoryLink('https://podcasts.apple.com/us/podcast/x/id1578009599'),
		);
	}

	public function testApplePodcastWithoutAFeed(): void {
		$this->directory->method('feedUrl')->willReturn(null);

		$this->assertFalse($this->resolver->fromDirectoryLink('https://podcasts.apple.com/us/podcast/x/id1'));
	}

	public function testDirectoryDownLeavesTheLinkAsItIs(): void {
		$this->directory->method('feedUrl')->willThrowException(new \RuntimeException('down'));

		$this->assertNull($this->resolver->fromDirectoryLink('https://podcasts.apple.com/us/podcast/x/id1'));
	}

	public function testOtherLinksAreNotDirectoryLinks(): void {
		$this->directory->expects($this->never())->method('feedUrl');

		$this->assertNull($this->resolver->fromDirectoryLink('https://pca.st/podcast/abc'));
	}

	/**
	 * @return array<string, array{string, string, ?string}>
	 */
	public static function pages(): array {
		return [
			'absolute' => [
				'<html><head><link rel="alternate" type="application/rss+xml" title="Feed" href="https://feeds.example.com/show.xml"></head></html>',
				'https://show.example.com/',
				'https://feeds.example.com/show.xml',
			],
			'root relative' => [
				'<link rel="stylesheet" href="/s.css"><link rel="alternate" type="application/rss+xml" href="/feed/mp3/">',
				'https://destinationlinux.org/episodes/1',
				'https://destinationlinux.org/feed/mp3/',
			],
			'page relative' => [
				'<link rel="Alternate" type="application/atom+xml; charset=utf-8" href="feed.xml">',
				'https://example.com/shows/mine/index.html',
				'https://example.com/shows/mine/feed.xml',
			],
			'scheme relative' => [
				'<link rel="alternate" type="application/rss+xml" href="//cdn.example.com/f.rss">',
				'https://example.com/',
				'https://cdn.example.com/f.rss',
			],
			'translation, not a feed' => [
				'<link rel="alternate" hreflang="de" href="https://example.com/de/">',
				'https://example.com/',
				null,
			],
			'no feed' => ['<html><body>hello</body></html>', 'https://example.com/', null],
			'empty' => ['', 'https://example.com/', null],
		];
	}

	#[DataProvider('pages')]
	public function testFeedLinkIn(string $html, string $page, ?string $expected): void {
		$this->assertSame($expected, PodcastFeedResolver::feedLinkIn($html, $page));
	}

	public function testDiscoverDownloadsThePage(): void {
		$this->fetcher->expects($this->once())->method('fetch')->with('https://show.example.com/')
			->willReturn(new FeedFetchResult(true, '<link rel="alternate" type="application/rss+xml" href="/rss">', null, null));

		$this->assertSame('https://show.example.com/rss', $this->resolver->discover('https://show.example.com/'));
	}

	public function testDiscoverGivesUpWhenThePageCantBeDownloaded(): void {
		$this->fetcher->method('fetch')->willThrowException(new \RuntimeException('cURL error 6'));

		$this->assertNull($this->resolver->discover('https://gone.example/'));
	}
}
