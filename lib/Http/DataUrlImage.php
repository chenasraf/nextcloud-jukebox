<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Http;

/**
 * An image stored as a `data:` URL, decoded for serving as a file.
 *
 * Only raster types are accepted: the data comes from podcast feeds, and SVG
 * or HTML served from Nextcloud's origin could run script there.
 */
final class DataUrlImage {
	private const SAFE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif'];

	private function __construct(
		public readonly string $mime,
		public readonly string $bytes,
	) {
	}

	public static function parse(?string $dataUrl): ?self {
		if ($dataUrl === null || !preg_match('#^data:([a-z0-9.+/-]+);base64,(.+)$#is', $dataUrl, $m)) {
			return null;
		}
		$mime = strtolower($m[1]);
		if (!in_array($mime, self::SAFE_TYPES, true)) {
			return null;
		}
		$bytes = base64_decode($m[2], true);
		if ($bytes === false || $bytes === '') {
			return null;
		}
		return new self($mime, $bytes);
	}
}
