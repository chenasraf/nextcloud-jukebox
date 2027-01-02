<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

/**
 * Why a podcast feed couldn't be read, worked out from the error message kept
 * on its subscription. The message stays as it is for admins and logs; the
 * reason lets clients explain the failure in plain words.
 *
 * It reads the message rather than the exception so that errors stored before
 * a reason existed, and those relayed from gPodder syncs, are explained too.
 */
final class PodcastFeedError {
	/** The server couldn't open a connection to the feed's site */
	public const UNREACHABLE = 'unreachable';
	/** The site accepted the connection but took too long to send the feed */
	public const TIMEOUT = 'timeout';
	/** The feed's domain name doesn't resolve */
	public const HOST_NOT_FOUND = 'host_not_found';
	/** The site says there's no feed at this address (404, 410) */
	public const NOT_FOUND = 'not_found';
	/** The site refuses to hand the feed over (401, 403) */
	public const DENIED = 'denied';
	/** The site failed while answering (5xx) */
	public const SERVER_ERROR = 'server_error';
	/** Something came back, but it isn't a podcast feed */
	public const NOT_A_FEED = 'not_a_feed';
	/** A secure connection to the site couldn't be set up */
	public const SECURE_CONNECTION = 'secure_connection';
	/**
	 * The podcast plays only in Apple Podcasts: Apple lists no feed for it.
	 * Only subscribing reports it; a stored error never has this reason.
	 */
	public const NO_PUBLIC_FEED = 'no_public_feed';
	public const OTHER = 'other';

	/**
	 * @return self::*|null Null when there's no error
	 */
	public static function reason(?string $message): ?string {
		if ($message === null || $message === '') {
			return null;
		}

		if (preg_match('/cURL error (\d+)/', $message, $m) === 1) {
			return match ((int)$m[1]) {
				6 => self::HOST_NOT_FOUND,
				7 => self::UNREACHABLE,
				// 28 covers both "Connection timed out" and "Operation timed out"
				28 => stripos($message, 'Connection timed out') !== false ? self::UNREACHABLE : self::TIMEOUT,
				35, 51, 53, 54, 58, 59, 60, 77, 80, 82, 83, 90, 91 => self::SECURE_CONNECTION,
				default => self::OTHER,
			};
		}

		if (preg_match('/resulted in a `(\d{3})\b/', $message, $m) === 1) {
			$status = (int)$m[1];
			return match (true) {
				$status === 404 || $status === 410 => self::NOT_FOUND,
				$status === 401 || $status === 403 => self::DENIED,
				$status >= 500 => self::SERVER_ERROR,
				default => self::OTHER,
			};
		}

		if (stripos($message, 'Failed to parse podcast feed') !== false
			|| stripos($message, 'feed could not be found') !== false
			|| stripos($message, 'invalid XML') !== false) {
			return self::NOT_A_FEED;
		}

		if (stripos($message, 'Connection timed out') !== false || stripos($message, 'Connection refused') !== false) {
			return self::UNREACHABLE;
		}
		if (stripos($message, 'Could not resolve host') !== false) {
			return self::HOST_NOT_FOUND;
		}

		return self::OTHER;
	}
}
