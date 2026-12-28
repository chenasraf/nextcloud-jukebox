<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

final class FeedFetchResult {
	public function __construct(
		/** False when the server answered "not modified" */
		public readonly bool $changed,
		/** The feed's XML when it changed */
		public readonly ?string $body,
		public readonly ?string $etag,
		public readonly ?string $lastModified,
	) {
	}
}
