<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Http;

use OCP\Http\Client\IResponse;

/**
 * An HTTP client response's body as text. `getBody()` is a string or a stream
 * depending on the request's options and the server version, and nullable on
 * Nextcloud 32 and up.
 */
final class ResponseBody {
	/**
	 * @param int|null $maxBytes Read no more than this from a stream
	 */
	public static function text(IResponse $response, ?int $maxBytes = null): string {
		/** @var mixed $body */
		$body = $response->getBody();
		if (is_string($body)) {
			return $maxBytes === null ? $body : substr($body, 0, $maxBytes);
		}
		if (is_resource($body)) {
			return (string)stream_get_contents($body, $maxBytes ?? -1);
		}
		return '';
	}
}
