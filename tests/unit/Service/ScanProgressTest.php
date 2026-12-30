<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\ScanProgress;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;

final class ScanProgressTest extends TestCase {
	private int $now = 1_700_000_000;
	/** @var array<string, string> */
	private array $stored = [];
	private int $writes = 0;
	private ScanProgress $progress;

	protected function setUp(): void {
		parent::setUp();
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn () => $this->now);

		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			fn (string $uid, string $app, string $key, string $default) => $this->stored["$uid/$key"] ?? $default,
		);
		$config->method('setUserValue')->willReturnCallback(function (string $uid, string $app, string $key, string $value): void {
			$this->stored["$uid/$key"] = $value;
			$this->writes++;
		});
		$config->method('deleteUserValue')->willReturnCallback(function (string $uid, string $app, string $key): void {
			unset($this->stored["$uid/$key"]);
		});

		$this->progress = new ScanProgress($config, $time);
	}

	public function testALibraryIsNotScannedTwiceAtOnce(): void {
		$this->assertTrue($this->progress->begin('alice', ScanProgress::MUSIC));
		$this->assertTrue($this->progress->isRunning('alice', ScanProgress::MUSIC));

		$this->assertFalse($this->progress->begin('alice', ScanProgress::MUSIC));
	}

	public function testOtherLibrariesAndOtherPeopleAreLeftFree(): void {
		$this->progress->begin('alice', ScanProgress::MUSIC);

		$this->assertFalse($this->progress->isRunning('alice', ScanProgress::VIDEOS));
		$this->assertTrue($this->progress->begin('bob', ScanProgress::MUSIC));
	}

	public function testAFinishedScanCanBeStartedAgain(): void {
		$this->progress->begin('alice', ScanProgress::MUSIC);
		$this->progress->end('alice', ScanProgress::MUSIC);

		$this->assertFalse($this->progress->isRunning('alice', ScanProgress::MUSIC));
		$this->assertTrue($this->progress->begin('alice', ScanProgress::MUSIC));
	}

	public function testAScanThatWentSilentCountsAsOver(): void {
		$this->progress->begin('alice', ScanProgress::MUSIC);

		$this->now += 299;
		$this->assertTrue($this->progress->isRunning('alice', ScanProgress::MUSIC));

		$this->now += 1;
		$this->assertFalse($this->progress->isRunning('alice', ScanProgress::MUSIC));
	}

	public function testALongScanStaysRunningWhileItKeepsWorking(): void {
		$this->progress->begin('alice', ScanProgress::MUSIC);

		for ($i = 0; $i < 40; $i++) {
			$this->now += 20;
			$this->progress->beat('alice', ScanProgress::MUSIC);
		}

		$this->assertTrue($this->progress->isRunning('alice', ScanProgress::MUSIC));
	}

	public function testSignsOfLifeAreNotSavedForEveryFile(): void {
		$this->progress->begin('alice', ScanProgress::MUSIC);

		for ($i = 0; $i < 100; $i++) {
			$this->progress->beat('alice', ScanProgress::MUSIC);
		}

		$this->assertSame(1, $this->writes);
	}
}
