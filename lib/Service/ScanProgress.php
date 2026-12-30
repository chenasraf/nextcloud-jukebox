<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\AppInfo\Application;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;

/**
 * Records which of a user's libraries is being scanned, so a second scan of the
 * same library isn't started beside it and a page can tell one is under way.
 *
 * IUserConfig replaces the IConfig user-value methods from Nextcloud 33, but the
 * app also runs on versions without it.
 *
 * @psalm-suppress DeprecatedMethod
 */
class ScanProgress {
	public const MUSIC = 'music';
	public const VIDEOS = 'videos';
	public const AUDIOBOOKS = 'audiobooks';
	public const KINDS = [self::MUSIC, self::VIDEOS, self::AUDIOBOOKS];

	/**
	 * A scan that was killed never reports its end, so one that has shown no
	 * sign of life for this long counts as over.
	 */
	private const STALE_AFTER = 300;

	/** Signs of life are saved no more often than this, to spare the database */
	private const BEAT_EVERY = 15;

	/** @var array<string, int> When each scan run by this process last saved a sign of life */
	private array $lastBeat = [];

	public function __construct(
		private IConfig $config,
		private ITimeFactory $time,
	) {
	}

	/**
	 * Mark a scan as started.
	 *
	 * @return bool False when that library is already being scanned
	 */
	public function begin(string $uid, string $kind): bool {
		if ($this->isRunning($uid, $kind)) {
			return false;
		}
		$this->save($uid, $kind);
		return true;
	}

	/** Report that a running scan is still working */
	public function beat(string $uid, string $kind): void {
		if ($this->time->getTime() - ($this->lastBeat["$uid/$kind"] ?? 0) >= self::BEAT_EVERY) {
			$this->save($uid, $kind);
		}
	}

	public function end(string $uid, string $kind): void {
		unset($this->lastBeat["$uid/$kind"]);
		$this->config->deleteUserValue($uid, Application::APP_ID, self::key($kind));
	}

	public function isRunning(string $uid, string $kind): bool {
		$last = (int)$this->config->getUserValue($uid, Application::APP_ID, self::key($kind), '0');
		return $last > 0 && $this->time->getTime() - $last < self::STALE_AFTER;
	}

	private function save(string $uid, string $kind): void {
		$now = $this->time->getTime();
		$this->lastBeat["$uid/$kind"] = $now;
		$this->config->setUserValue($uid, Application::APP_ID, self::key($kind), (string)$now);
	}

	private static function key(string $kind): string {
		return 'scan_' . $kind;
	}
}
