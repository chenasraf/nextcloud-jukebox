<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Http;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\IOutput;
use OCP\AppFramework\Http\StreamResponse;
use OCP\Http\Client\IClientService;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * Relays a remote audio or video stream to the browser through Nextcloud's
 * HTTP client, so the admin's proxy, the CA bundle and the block on local
 * addresses all apply.
 *
 * The client reads a whole body before returning, even with `stream`, which
 * never ends for a radio station and holds up a long episode. So the body goes
 * to a sink on PHP's output as it arrives, with the status and headers passed
 * on from `on_headers` first.
 *
 * Podcast links often pass through a chain of tracking redirects, longer than
 * the client's default of five. Raising the limit through `allow_redirects`
 * would replace the client's own redirect check against local addresses, so
 * redirects are followed here, each hop a request of its own that the client
 * checks.
 *
 * An HLS playlist, which stations that stream in segments serve, isn't passed
 * through as it arrives: its relative addresses would resolve against Jukebox.
 * It's fetched whole and sent with every address pointing at the station.
 *
 * @template-extends StreamResponse<Http::STATUS_OK|Http::STATUS_PARTIAL_CONTENT|Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE, array{}>
 */
final class RemoteMedia extends StreamResponse {
	private const MAX_REDIRECTS = 15;
	/** Far more than a live playlist's few dozen lines */
	private const MAX_PLAYLIST_BYTES = 1048576;

	/**
	 * @param array<string, string> $requestHeaders Sent to the remote server
	 * @param list<string> $passHeaders Remote response headers passed on to the browser
	 * @param array<string, string> $fixedHeaders Sent to the browser whatever the remote says
	 */
	public function __construct(
		private IClientService $clientService,
		private LoggerInterface $logger,
		private string $url,
		private array $requestHeaders = [],
		private array $passHeaders = ['Content-Type', 'Content-Length', 'Content-Range', 'Accept-Ranges'],
		private array $fixedHeaders = [],
	) {
		// The body comes from the remote server in callback(), not from a file
		parent::__construct('');
	}

	#[\Override]
	public function callback(IOutput $output): void {
		// Bytes go out as they come in, not when a buffer fills
		while (ob_get_level() > 0) {
			ob_end_flush();
		}
		$client = $this->clientService->newClient();
		// Byte ranges and lengths only mean something for the file as it is
		$headers = ['Accept-Encoding' => 'identity'] + $this->requestHeaders;
		$url = $this->url;
		try {
			for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
				$next = null;
				$playlist = false;
				// The client closes its sink when a request ends, redirects included
				/** @psalm-suppress ForbiddenCode Writes to this response, not a remote URL */
				$sink = fopen('php://output', 'wb');
				if ($sink === false) {
					throw new \RuntimeException('Can’t write the response');
				}
				try {
					$client->get($url, [
						'headers' => $headers,
						'sink' => $sink,
						'allow_redirects' => false,
						'http_errors' => false,
						// Relaying lasts as long as the media plays: only connecting is timed
						'timeout' => 0,
						'connect_timeout' => 15,
						'on_headers' => function (ResponseInterface $response) use ($output, $url, &$next, &$playlist): void {
							$location = $response->getHeaderLine('Location');
							$status = $response->getStatusCode();
							if ($status >= 300 && $status < 400 && $location !== '') {
								$next = self::resolve($url, $location);
								// Stops this request before its body reaches the browser
								throw new \RuntimeException('Redirected');
							}
							if ($status >= 200 && $status < 300 && HlsPlaylist::is($response->getHeaderLine('Content-Type'), $url)) {
								$playlist = true;
								throw new \RuntimeException('HLS playlist');
							}
							$output->setHttpResponseCode($status);
							// Nextcloud has already set a "200 OK" status line, and under PHP-FPM
							// that line wins over the code alone: without a line of its own, a
							// 206 leaves as 200 and the browser can't seek
							$output->setHeader(sprintf('%s %d %s', $_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1', $status, $response->getReasonPhrase()));
							foreach ($this->passHeaders as $name) {
								$value = $response->getHeaderLine($name);
								if ($value !== '') {
									$output->setHeader($name . ': ' . $value);
								}
							}
							foreach ($this->fixedHeaders as $name => $value) {
								$output->setHeader($name . ': ' . $value);
							}
						},
					]);
				} catch (\Throwable $e) {
					if ($next === null && !$playlist) {
						throw $e;
					}
				}
				if ($playlist) {
					$this->sendPlaylist($output, $url, $headers);
					return;
				}
				if ($next === null) {
					return;
				}
				$url = $next;
			}
			throw new \RuntimeException('Too many redirects');
		} catch (\Throwable $e) {
			$this->logger->warning('Couldn’t relay remote media: ' . $e->getMessage(), ['url' => $this->url]);
			if (!headers_sent()) {
				$output->setHttpResponseCode(Http::STATUS_BAD_GATEWAY);
			}
		}
	}

	/**
	 * @param array<string, string> $headers
	 */
	private function sendPlaylist(IOutput $output, string $url, array $headers): void {
		$response = $this->clientService->newClient()->get($url, [
			'headers' => $headers,
			'allow_redirects' => false,
			'timeout' => 15,
		]);
		$body = HlsPlaylist::absolute(ResponseBody::text($response, self::MAX_PLAYLIST_BYTES), $url);
		$output->setHttpResponseCode(Http::STATUS_OK);
		$output->setHeader(sprintf('%s 200 OK', $_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1'));
		$output->setHeader('Content-Type: application/vnd.apple.mpegurl');
		$output->setHeader('Content-Length: ' . strlen($body));
		// A live playlist changes every few seconds and the player fetches it again
		$output->setHeader('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
		$output->setOutput($body);
	}

	/**
	 * Where a Location header points, relative to the URL that sent it
	 */
	public static function resolve(string $base, string $location): string {
		if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $location) === 1) {
			return $location;
		}
		$parts = parse_url($base);
		$scheme = $parts['scheme'] ?? 'https';
		if (str_starts_with($location, '//')) {
			return $scheme . ':' . $location;
		}
		$origin = $scheme . '://' . ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
		if (str_starts_with($location, '/')) {
			return $origin . $location;
		}
		$path = $parts['path'] ?? '/';
		return $origin . substr($path, 0, (int)strrpos($path, '/') + 1) . $location;
	}
}
