<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Http;

/**
 * Artist and album names travel in URLs as URL-safe base64 (`-`/`_`, no padding),
 * because standard base64 can contain `/` and break the route. The standard
 * alphabet never contains `-` or `_`, so links made with it still decode.
 */
final class PathSlug {
	/**
	 * The slug the frontend's hashedPath() makes: URL-safe base64, unpadded.
	 */
	public static function encode(string $name): string {
		return rtrim(strtr(base64_encode($name), '+/', '-_'), '=');
	}

	/**
	 * @return string|false The decoded UTF-8 name, or false if the slug is invalid
	 */
	public static function decode(string $slug): string|false {
		$base64 = strtr($slug, '-_', '+/');
		$padding = strlen($base64) % 4;
		if ($padding !== 0) {
			$base64 .= str_repeat('=', 4 - $padding);
		}

		$decoded = base64_decode($base64, true);
		if ($decoded === false || !mb_check_encoding($decoded, 'UTF-8')) {
			return false;
		}
		return $decoded;
	}
}
