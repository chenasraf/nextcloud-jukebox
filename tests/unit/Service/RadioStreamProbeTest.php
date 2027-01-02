<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Db\RadioStation;
use OCA\Jukebox\Service\RadioStreamProbe;
use PHPUnit\Framework\TestCase;

class RadioStreamProbeTest extends TestCase {
	/**
	 * @param array<string, string> $headers
	 * @return callable(string): string
	 */
	private function response(array $headers): callable {
		$lower = array_change_key_case($headers);
		return fn (string $name): string => $lower[strtolower($name)] ?? '';
	}

	public function testIcecastHeadersDescribeTheStation(): void {
		$described = RadioStreamProbe::describe($this->response([
			'Content-Type' => 'audio/aac',
			'icy-name' => 'Radio Paradise (128k aac)',
			'icy-url' => 'https://radioparadise.com',
			'icy-genre' => 'Eclectic',
			'icy-br' => '128',
		]));

		$this->assertSame([
			'contentType' => 'audio/aac',
			'name' => 'Radio Paradise (128k aac)',
			'homepage' => 'https://radioparadise.com',
			'genre' => 'Eclectic',
			'bitrate' => 128,
			'codec' => 'AAC',
		], $described);
	}

	public function testOddHeaderValues(): void {
		$described = RadioStreamProbe::describe($this->response([
			'Content-Type' => 'audio/mpeg; charset=binary',
			'icy-br' => '128,128',
			'icy-url' => 'www.example.com',
		]));

		$this->assertSame('audio/mpeg', $described['contentType']);
		$this->assertSame(128, $described['bitrate']);
		$this->assertSame('MP3', $described['codec']);
		$this->assertNull($described['homepage']);
		$this->assertNull($described['name']);
	}

	public function testWebPagesAreNotStreams(): void {
		$this->assertTrue(RadioStreamProbe::isWebPage('text/html'));
		$this->assertFalse(RadioStreamProbe::isWebPage('audio/mpeg'));
		$this->assertFalse(RadioStreamProbe::isWebPage(null));
	}

	public function testCustomStationIdsAreStableUuids(): void {
		$uuid = RadioStation::customUuid('https://stream.example.com/live');

		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid);
		$this->assertSame($uuid, RadioStation::customUuid(' https://stream.example.com/live '));
		$this->assertNotSame($uuid, RadioStation::customUuid('https://stream.example.com/other'));
	}

	public function testOnlyStationsAddedByLinkAreCustom(): void {
		$custom = new RadioStation();
		$custom->setRawData('{"custom":true}');
		$listed = new RadioStation();
		$listed->setRawData('{"stationuuid":"x"}');

		$this->assertTrue($custom->isCustom());
		$this->assertFalse($listed->isCustom());
		$this->assertFalse((new RadioStation())->isCustom());
	}
}
