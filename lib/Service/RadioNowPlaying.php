<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\Controller\RadioController;
use OCP\Http\Client\IClientService;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * What a radio station is playing, from the song titles Icecast and SHOUTcast
 * servers weave into the stream (ICY metadata) when asked.
 *
 * Listeners hear the stream through Jukebox, so their browser never sees these
 * titles; Jukebox opens a short connection of its own to read one.
 */
class RadioNowPlaying {
	/** Stations change songs every few minutes; listeners of one station share a lookup */
	private const CACHE_SECONDS = 15;
	/** Servers put metadata every 8–64 KB; more than this and something is off */
	private const MAX_METAINT = 256 * 1024;

	private ICache $cache;

	public function __construct(
		private IClientService $clientService,
		ICacheFactory $cacheFactory,
		private LoggerInterface $logger,
	) {
		$this->cache = $cacheFactory->createDistributed('jukebox-radio-now-playing');
	}

	/**
	 * @return string|null The song, as the station names it ("Artist - Title"); null when it doesn't say
	 */
	public function title(string $streamUrl): ?string {
		$key = hash('xxh128', $streamUrl);
		/** @var mixed $cached */
		$cached = $this->cache->get($key);
		if (is_array($cached)) {
			return is_string($cached['title'] ?? null) ? $cached['title'] : null;
		}
		$title = $this->read($streamUrl);
		$this->cache->set($key, ['title' => $title], self::CACHE_SECONDS);
		return $title;
	}

	private function read(string $streamUrl): ?string {
		if (!in_array(parse_url($streamUrl, PHP_URL_SCHEME), ['http', 'https'], true)) {
			return null;
		}
		/** @psalm-suppress ForbiddenCode An in-memory buffer */
		$sink = fopen('php://temp', 'w+b');
		if ($sink === false) {
			return null;
		}
		$interval = 0;
		try {
			// A radio stream never ends, so the transfer is stopped as soon as one
			// metadata block has arrived: an audio block of `icy-metaint` bytes, a
			// length byte, then up to 255 × 16 bytes of metadata
			$this->clientService->newClient()->get($streamUrl, [
				'sink' => $sink,
				'timeout' => 8,
				'headers' => ['Icy-MetaData' => '1', 'User-Agent' => RadioController::USER_AGENT],
				'on_headers' => function (ResponseInterface $response) use (&$interval): void {
					$interval = (int)$response->getHeaderLine('icy-metaint');
					if ($interval <= 0 || $interval > self::MAX_METAINT) {
						throw new \RuntimeException('The stream sends no song titles');
					}
				},
				// Guzzle's own progress option only gives up at the timeout; curl's stops at once
				'curl' => [
					CURLOPT_NOPROGRESS => false,
					CURLOPT_XFERINFOFUNCTION => function (mixed $handle, int $total, int $downloaded) use (&$interval): int {
						return $interval > 0 && $downloaded >= $interval + 1 + 255 * 16 ? 1 : 0;
					},
				],
			]);
		} catch (\Throwable $e) {
			// Stopping the transfer ends in an error too; only a short read is a failure
			if (ftell($sink) <= $interval) {
				$this->logger->debug('Couldn’t read what a radio station is playing: ' . $e->getMessage(), ['url' => $streamUrl]);
				fclose($sink);
				return null;
			}
		}
		try {
			rewind($sink);
			if ($interval <= 0 || self::readBytes($sink, $interval) === null) {
				return null;
			}
			$length = self::readBytes($sink, 1);
			$metadata = $length === null ? null : self::readBytes($sink, ord($length) * 16);
			return $metadata === null ? null : self::parse($metadata);
		} finally {
			fclose($sink);
		}
	}

	/**
	 * The song in an ICY metadata block: `StreamTitle='Artist - Title';StreamUrl='…';`
	 */
	public static function parse(string $metadata): ?string {
		$metadata = rtrim($metadata, "\0");
		if (preg_match("/StreamTitle='(.*?)';(?:Stream[A-Za-z]+=|$)/s", $metadata, $m) !== 1) {
			return null;
		}
		$title = trim($m[1]);
		// Most stations send UTF-8; old ones send Latin-1
		if (!mb_check_encoding($title, 'UTF-8')) {
			$title = (string)mb_convert_encoding($title, 'UTF-8', 'ISO-8859-1');
		}
		// Some stations send a bare " - " or the station's own name between songs
		return $title === '' || $title === '-' ? null : $title;
	}

	/**
	 * @param resource $stream
	 */
	private static function readBytes($stream, int $count): ?string {
		if ($count === 0) {
			return '';
		}
		$data = '';
		while (strlen($data) < $count && !feof($stream)) {
			$chunk = fread($stream, $count - strlen($data));
			if ($chunk === false || $chunk === '') {
				break;
			}
			$data .= $chunk;
		}
		return strlen($data) === $count ? $data : null;
	}
}
