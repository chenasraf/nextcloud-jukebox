<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\FeedFetchResult;
use OCA\Jukebox\Service\PodcastFeedFetcher;
use OCA\Jukebox\Service\PodcastFeedParserService;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PodcastFeedParserServiceTest extends TestCase {
	private function parser(?PodcastFeedFetcher $fetcher = null, ?IClientService $clients = null): PodcastFeedParserService {
		return new PodcastFeedParserService(
			$this->createMock(\Psr\Log\LoggerInterface::class),
			$fetcher ?? $this->createMock(PodcastFeedFetcher::class),
			$clients ?? $this->createMock(IClientService::class),
		);
	}

	private function clientReturning(string $body): IClientService {
		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn($body);
		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturn($response);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);
		return $clients;
	}

	public function testSubscriptionMetadataComesThroughTheFetcher(): void {
		$fetcher = $this->createMock(PodcastFeedFetcher::class);
		$fetcher->expects($this->once())->method('fetch')->with('https://example.com/feed.xml')
			->willReturn(new FeedFetchResult(true, '<?xml version="1.0"?><rss version="2.0"><channel><title>Show &amp; Tell</title><description>About</description></channel></rss>', null, null));

		$meta = $this->parser($fetcher)->parseSubscriptionMetadata('https://example.com/feed.xml');

		$this->assertSame('Show & Tell', $meta['title']);
	}

	public function testSubscriptionMetadataFromADownloadedFeed(): void {
		$fetcher = $this->createMock(PodcastFeedFetcher::class);
		$fetcher->expects($this->never())->method('fetch');

		$meta = $this->parser($fetcher)->parseSubscriptionMetadataFromXml(
			'<?xml version="1.0"?><rss version="2.0"><channel><title>Show &amp; Tell</title><description>About</description>'
			. '<image><url>https://example.com/cover.jpg</url></image></channel></rss>',
		);

		$this->assertSame('Show & Tell', $meta['title']);
		$this->assertSame('https://example.com/cover.jpg', $meta['imageUrl']);
	}

	public function testAFeedThatCantBeDownloadedFailsCleanly(): void {
		$fetcher = $this->createMock(PodcastFeedFetcher::class);
		$fetcher->method('fetch')->willThrowException(new \RuntimeException('Host violates local access rules'));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('local access rules');
		$this->parser($fetcher)->parseSubscriptionMetadata('http://127.0.0.1/feed.xml');
	}

	public function testImageBecomesADataUri(): void {
		// A 1×1 PNG
		$png = (string)base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

		$uri = $this->parser(clients: $this->clientReturning($png))->fetchImageBase64('https://example.com/a.png');

		$this->assertSame('data:image/png;base64,' . base64_encode($png), $uri);
	}

	public function testSomethingThatIsntAnImageIsDropped(): void {
		$parser = $this->parser(clients: $this->clientReturning('<html>Not found</html>'));

		$this->assertNull($parser->fetchImageBase64('https://example.com/a.png'));
		$this->assertNull($parser->fetchImageBase64('not a url'));
	}

	/**
	 * @return array<string, array{?string, ?string}>
	 */
	public static function titles(): array {
		return [
			'null stays null' => [null, null],
			'plain text is unchanged' => ['Late Night Linux', 'Late Night Linux'],
			'escaped ampersand' => ['Galaxy Note 10 &amp; Note 10+', 'Galaxy Note 10 & Note 10+'],
			'numeric and named entities' => ['It&#039;s &quot;Real&quot; &hellip;', 'It\'s "Real" …'],
			'markup is dropped' => ['<b>Episode</b> 1', 'Episode 1'],
			'surrounding space is trimmed' => ["  Episode 2\n", 'Episode 2'],
		];
	}

	#[DataProvider('titles')]
	public function testPlainText(?string $input, ?string $expected): void {
		$this->assertSame($expected, PodcastFeedParserService::plainText($input));
	}

	public function testReadsShowNotesAndBothKindsOfChapters(): void {
		$xml = <<<XML
			<?xml version="1.0" encoding="UTF-8"?>
			<rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/"
			     xmlns:podcast="https://podcastindex.org/namespace/1.0" xmlns:psc="http://podlove.org/simple-chapters">
			  <channel>
			    <title>Test</title>
			    <item>
			      <guid>linked</guid>
			      <title>Linked chapters</title>
			      <description>Short summary</description>
			      <content:encoded><![CDATA[<p>Full <a href="https://example.com">notes</a></p>]]></content:encoded>
			      <podcast:chapters url="https://example.com/ep1.json" type="application/json+chapters" />
			      <enclosure url="https://example.com/ep1.mp3" type="audio/mpeg" length="1" />
			    </item>
			    <item>
			      <guid>inline</guid>
			      <title>Inline chapters</title>
			      <description>Only a summary</description>
			      <psc:chapters version="1.2">
			        <psc:chapter start="00:00:00" title="Hello" />
			        <psc:chapter start="00:05:30.5" title="Main topic" href="https://example.com/topic" />
			      </psc:chapters>
			      <enclosure url="https://example.com/ep2.mp3" type="audio/mpeg" length="1" />
			    </item>
			  </channel>
			</rss>
			XML;
		$parser = $this->parser();

		[$linked, $inline] = $parser->parseEpisodesFromXml($xml);

		$this->assertStringContainsString('Full', (string)$linked['description']);
		$this->assertStringContainsString('notes', (string)$linked['description']);
		$this->assertSame('https://example.com/ep1.json', $linked['chaptersUrl']);
		$this->assertNull($linked['chapters']);

		$this->assertSame('Only a summary', $inline['description']);
		$this->assertNull($inline['chaptersUrl']);
		$this->assertSame([
			['start' => 0.0, 'title' => 'Hello', 'image' => null, 'url' => null],
			['start' => 330.5, 'title' => 'Main topic', 'image' => null, 'url' => 'https://example.com/topic'],
		], $inline['chapters']);
	}
}
