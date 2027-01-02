<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\PodcastFeedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PodcastFeedErrorTest extends TestCase {
	/**
	 * @return array<string, array{?string, ?string}>
	 */
	public static function messages(): array {
		return [
			'no error' => [null, null],
			'empty' => ['', null],
			'connection timeout' => [
				'cURL error 28: Connection timed out after 30001 milliseconds (see https://curl.se/libcurl/c/libcurl-errors.html) for https://nextcloud.com/feed/mp3/',
				PodcastFeedError::UNREACHABLE,
			],
			'slow transfer' => [
				'cURL error 28: Operation timed out after 30000 milliseconds with 1024 bytes received',
				PodcastFeedError::TIMEOUT,
			],
			'refused' => ['cURL error 7: Failed to connect to example.com port 443: Connection refused', PodcastFeedError::UNREACHABLE],
			'dns' => ['cURL error 6: Could not resolve host: gone.example', PodcastFeedError::HOST_NOT_FOUND],
			'tls' => ['cURL error 60: SSL certificate problem: certificate has expired', PodcastFeedError::SECURE_CONNECTION],
			'404 via subscribe' => [
				'Failed to download podcast feed: Client error: `GET https://theswitchcast.libsyn.com/rss` resulted in a `404 Not Found` response:' . "\n<!DOCTYPE html>",
				PodcastFeedError::NOT_FOUND,
			],
			'410' => ['Client error: `GET https://x/rss` resulted in a `410 Gone` response', PodcastFeedError::NOT_FOUND],
			'403' => ['Client error: `GET https://x/rss` resulted in a `403 Forbidden` response', PodcastFeedError::DENIED],
			'503' => ['Server error: `GET https://x/rss` resulted in a `503 Service Unavailable` response', PodcastFeedError::SERVER_ERROR],
			'429' => ['Client error: `GET https://x/rss` resulted in a `429 Too Many Requests` response', PodcastFeedError::OTHER],
			'web page' => [
				'Failed to parse podcast feed: A feed could not be found at ``. This does not appear to be a valid RSS or Atom feed.',
				PodcastFeedError::NOT_A_FEED,
			],
			'gpodder relayed' => ['Connection timed out', PodcastFeedError::UNREACHABLE],
			'unknown' => ['Something odd happened', PodcastFeedError::OTHER],
		];
	}

	#[DataProvider('messages')]
	public function testReason(?string $message, ?string $expected): void {
		$this->assertSame($expected, PodcastFeedError::reason($message));
	}
}
