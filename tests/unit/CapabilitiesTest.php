<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Tests\Unit;

use OCA\Jukebox\Capabilities;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;

final class CapabilitiesTest extends TestCase {
	public function testReportsTheInstalledJukeboxVersion(): void {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppVersion')->with('jukebox')->willReturn('1.2.3');

		$this->assertSame(['jukebox' => ['version' => '1.2.3']], (new Capabilities($apps))->getCapabilities());
	}
}
