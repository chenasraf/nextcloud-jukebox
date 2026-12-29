<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox;

use OCA\Jukebox\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\Capabilities\ICapability;

/**
 * Tells clients such as the mobile app which Jukebox version the server
 * runs, so they can offer only what this server supports
 */
class Capabilities implements ICapability {
	public function __construct(
		private IAppManager $appManager,
	) {
	}

	/**
	 * @return array{jukebox: array{version: string}}
	 */
	#[\Override]
	public function getCapabilities(): array {
		return [
			Application::APP_ID => [
				'version' => $this->appManager->getAppVersion(Application::APP_ID),
			],
		];
	}
}
