<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Migration;

use Closure;
use OCA\Jukebox\AppInfo\Application;
use OCA\Jukebox\Service\SettingsService;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Moves per-user settings stored as `<name>_<uid>` app config keys into each
 * user's preferences.
 */
class Version1Date20261228000000 extends SimpleMigrationStep {
	public function __construct(
		private IAppConfig $appConfig,
		private IConfig $config,
	) {
	}

	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$moved = 0;
		foreach ($this->appConfig->getAllValues(Application::APP_ID) as $key => $value) {
			foreach (SettingsService::USER_KEYS as $name) {
				$prefix = $name . '_';
				if (!str_starts_with($key, $prefix) || strlen($key) === strlen($prefix)) {
					continue;
				}
				$userId = substr($key, strlen($prefix));

				// A preference saved after the old key was written is newer: keep it
				if (!in_array($name, $this->config->getUserKeys($userId, Application::APP_ID), true)) {
					$this->config->setUserValue($userId, Application::APP_ID, $name, is_bool($value) ? ($value ? '1' : '0') : (is_scalar($value) ? (string)$value : ''));
				}
				$this->appConfig->deleteKey(Application::APP_ID, $key);
				$moved++;
				break;
			}
		}

		if ($moved > 0) {
			$output->info("Moved $moved per-user Jukebox settings to user preferences");
		}
	}
}
