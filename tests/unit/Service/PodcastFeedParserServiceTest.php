<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\PodcastFeedParserService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PodcastFeedParserServiceTest extends TestCase {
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
		$parser = new PodcastFeedParserService($this->createMock(\Psr\Log\LoggerInterface::class));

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
