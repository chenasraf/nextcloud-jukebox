<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\Controller\RadioController;
use OCP\Http\Client\IClientService;
use Psr\Http\Message\ResponseInterface;

/**
 * What a radio stream says about itself: Icecast and Shoutcast servers send
 * the station's name, genre, homepage and bitrate in `icy-*` headers before
 * the audio. Only the headers are read.
 */
class RadioStreamProbe {
	private const TIMEOUT_SECONDS = 10;

	public function __construct(
		private IClientService $clientService,
	) {
	}

	/**
	 * @return array{contentType: ?string, name: ?string, homepage: ?string, genre: ?string, bitrate: ?int, codec: ?string}
	 * @throws \Throwable When the stream can't be reached
	 */
	public function probe(string $url): array {
		// The client reads a whole body before returning, even with `stream`,
		// and a stream never ends: the headers are taken as they arrive and
		// the download stopped there
		$headers = null;
		try {
			$this->clientService->newClient()->get($url, [
				'timeout' => self::TIMEOUT_SECONDS,
				'headers' => ['Icy-MetaData' => '1', 'User-Agent' => RadioController::USER_AGENT],
				'on_headers' => function (ResponseInterface $response) use (&$headers): void {
					// A redirect's headers describe the redirect: wait for the stream's
					if ($response->getStatusCode() >= 300 && $response->getStatusCode() < 400) {
						return;
					}
					$headers = $response;
					throw new \RuntimeException('Headers read');
				},
			]);
		} catch (\Throwable $e) {
			if ($headers === null) {
				throw $e;
			}
		}
		if ($headers === null) {
			throw new \RuntimeException('The stream sent no headers');
		}
		$response = $headers;
		if ($response->getStatusCode() >= 400) {
			throw new \RuntimeException('The stream answered ' . $response->getStatusCode());
		}
		return self::describe(fn (string $name): string => $response->getHeaderLine($name));
	}

	/**
	 * @param callable(string): string $header A response header's value, '' when missing
	 * @return array{contentType: ?string, name: ?string, homepage: ?string, genre: ?string, bitrate: ?int, codec: ?string}
	 */
	public static function describe(callable $header): array {
		$value = static function (string $name) use ($header): ?string {
			$text = trim($header($name));
			return $text === '' ? null : $text;
		};
		$contentType = $value('Content-Type');
		$type = $contentType === null ? null : strtolower(trim(explode(';', $contentType)[0]));
		$homepage = $value('icy-url');
		// "128" or, from some servers, "128,128"
		$bitrate = $value('icy-br');
		return [
			'contentType' => $type,
			'name' => $value('icy-name'),
			'homepage' => $homepage !== null && preg_match('#^https?://#i', $homepage) === 1 ? $homepage : null,
			'genre' => $value('icy-genre'),
			'bitrate' => $bitrate !== null && preg_match('/^\d+/', $bitrate, $m) === 1 ? (int)$m[0] : null,
			'codec' => match ($type) {
				'audio/mpeg', 'audio/mp3' => 'MP3',
				'audio/aac', 'audio/aacp', 'audio/x-aac' => 'AAC',
				'audio/ogg', 'application/ogg' => 'OGG',
				'audio/flac' => 'FLAC',
				'audio/opus' => 'OPUS',
				default => null,
			},
		];
	}

	/**
	 * Whether the answer is a web page or document rather than audio, as when
	 * someone pastes a station's website instead of its stream
	 */
	public static function isWebPage(?string $contentType): bool {
		return $contentType !== null && in_array($contentType, ['text/html', 'application/xhtml+xml', 'application/json'], true);
	}
}
