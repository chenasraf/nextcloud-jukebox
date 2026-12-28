<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\Opml;
use PHPUnit\Framework\TestCase;

class OpmlTest extends TestCase {
	public function testReadsFeedsAtAnyDepthOnce(): void {
		$xml = <<<XML
			<?xml version="1.0"?>
			<opml version="1.0">
			  <head><title>From another app</title></head>
			  <body>
			    <outline text="Tech">
			      <outline type="rss" text="Show A" xmlUrl="https://a.example/feed" />
			      <outline type="rss" title="Show B" text="ignored" xmlurl="http://b.example/rss" />
			    </outline>
			    <outline type="rss" text="" xmlUrl="https://c.example/feed" />
			    <outline type="rss" text="Show A again" xmlUrl="https://a.example/feed" />
			    <outline type="rss" text="Not a web feed" xmlUrl="file:///etc/passwd" />
			    <outline text="No feed address" />
			  </body>
			</opml>
			XML;

		$this->assertSame([
			['url' => 'https://a.example/feed', 'title' => 'Show A'],
			['url' => 'http://b.example/rss', 'title' => 'Show B'],
			['url' => 'https://c.example/feed', 'title' => null],
		], Opml::parse($xml));
	}

	public function testRejectsWhatIsntOpml(): void {
		$this->expectException(\InvalidArgumentException::class);
		Opml::parse('<rss><channel /></rss>');
	}

	public function testRejectsBrokenXml(): void {
		$this->expectException(\InvalidArgumentException::class);
		Opml::parse('<opml><body>');
	}

	public function testNeverReadsExternalEntities(): void {
		$xml = '<?xml version="1.0"?><!DOCTYPE opml [<!ENTITY x SYSTEM "file:///etc/hosts">]>'
			. '<opml><body><outline text="&x;" xmlUrl="https://a.example/feed" /></body></opml>';
		try {
			$feeds = Opml::parse($xml);
		} catch (\InvalidArgumentException) {
			// Refusing the file is as good as not reading the entity
			$this->addToAssertionCount(1);
			return;
		}
		$this->assertStringNotContainsString('localhost', (string)($feeds[0]['title'] ?? ''));
	}

	public function testExportRoundTrips(): void {
		$feeds = [
			['url' => 'https://a.example/feed?x=1&y=2', 'title' => 'Tom & Jerry <Live>'],
			['url' => 'https://b.example/feed', 'title' => null],
		];
		$this->assertSame([
			['url' => 'https://a.example/feed?x=1&y=2', 'title' => 'Tom & Jerry <Live>'],
			['url' => 'https://b.example/feed', 'title' => 'https://b.example/feed'],
		], Opml::parse(Opml::build($feeds, 'Jukebox podcasts')));
	}
}
