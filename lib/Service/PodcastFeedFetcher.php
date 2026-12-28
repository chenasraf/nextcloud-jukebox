<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCP\Http\Client\IClientService;

/**
 * Downloads podcast feeds, asking the server whether they changed since the
 * last download so an unchanged feed costs one small request.
 */
class PodcastFeedFetcher {
	private const TIMEOUT_SECONDS = 30;

	public function __construct(
		private IClientService $clientService,
	) {
	}

	/**
	 * @param string|null $etag The ETag from the last download
	 * @param string|null $lastModified The Last-Modified from the last download
	 * @throws \Throwable When the feed can't be downloaded
	 */
	public function fetch(string $url, ?string $etag = null, ?string $lastModified = null, ?int $timeout = null): FeedFetchResult {
		$headers = ['Accept' => 'application/rss+xml, application/atom+xml, application/xml;q=0.9, */*;q=0.8'];
		if ($etag !== null && $etag !== '') {
			$headers['If-None-Match'] = $etag;
		}
		if ($lastModified !== null && $lastModified !== '') {
			$headers['If-Modified-Since'] = $lastModified;
		}

		$response = $this->clientService->newClient()->get($url, [
			'headers' => $headers,
			'timeout' => $timeout ?? self::TIMEOUT_SECONDS,
		]);

		if ($response->getStatusCode() === 304) {
			return new FeedFetchResult(false, null, $etag, $lastModified);
		}

		$body = $response->getBody();
		if (is_resource($body)) {
			$body = (string)stream_get_contents($body);
		}
		return new FeedFetchResult(
			true,
			$body,
			$response->getHeader('ETag') ?: null,
			$response->getHeader('Last-Modified') ?: null,
		);
	}
}
