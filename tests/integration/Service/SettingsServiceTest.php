<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Integration\Service;

use OCA\Jukebox\AppInfo\Application;
use OCA\Jukebox\Migration\Version1Date20261228000000;
use OCA\Jukebox\Service\SettingsService;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\Migration\IOutput;
use OCP\Server;
use PHPUnit\Framework\TestCase;

class SettingsServiceTest extends TestCase {
	private const USER = 'jukebox_test_user';
	private const APP_WIDE_KEY = 'test_app_wide_setting';

	private SettingsService $settings;
	private IConfig $config;
	private IAppConfig $appConfig;

	protected function setUp(): void {
		parent::setUp();
		$this->settings = Server::get(SettingsService::class);
		$this->config = Server::get(IConfig::class);
		$this->appConfig = Server::get(IAppConfig::class);
		$this->cleanUp();
	}

	protected function tearDown(): void {
		$this->cleanUp();
		parent::tearDown();
	}

	public function testStringsAreStoredAsUserPreferences(): void {
		$this->settings->setString(self::USER, 'music_folder_path', 'Media/Music');

		$this->assertSame('Media/Music', $this->settings->getString(self::USER, 'music_folder_path', 'Music'));
		$this->assertSame('Media/Music', $this->config->getUserValue(self::USER, Application::APP_ID, 'music_folder_path'));
		$this->assertFalse($this->appConfig->hasKey(Application::APP_ID, 'music_folder_path_' . self::USER));
	}

	public function testDefaultsApplyWhenUnset(): void {
		$this->assertSame('Music', $this->settings->getString(self::USER, 'music_folder_path', 'Music'));
		$this->assertFalse($this->settings->getBool(self::USER, 'download_podcast_episodes', false));
		$this->assertTrue($this->settings->getBool(self::USER, 'download_podcast_episodes', true));
	}

	public function testBoolsRoundTrip(): void {
		$this->settings->setBool(self::USER, 'download_podcast_episodes', true);
		$this->assertTrue($this->settings->getBool(self::USER, 'download_podcast_episodes', false));

		$this->settings->setBool(self::USER, 'download_podcast_episodes', false);
		$this->assertFalse($this->settings->getBool(self::USER, 'download_podcast_episodes', true));
	}

	public function testMigrationMovesPerUserAppConfigKeysToPreferences(): void {
		$this->appConfig->setValueString(Application::APP_ID, 'music_folder_path_' . self::USER, 'Old/Music');
		$this->appConfig->setValueString(Application::APP_ID, 'videos_folder_path_' . self::USER, 'Old/Videos');
		$this->appConfig->setValueBool(Application::APP_ID, 'download_podcast_episodes_' . self::USER, true);
		// An app-wide key that only shares a prefix shape must survive. It's a key
		// of the test's own: the tests run against a real instance, and rewriting
		// one Nextcloud owns (installed_version) with a type breaks its updates
		$this->appConfig->setValueString(Application::APP_ID, self::APP_WIDE_KEY, '0.0.0');

		$this->runMigration();

		$this->assertSame('Old/Music', $this->settings->getString(self::USER, 'music_folder_path', 'Music'));
		$this->assertSame('Old/Videos', $this->settings->getString(self::USER, 'videos_folder_path', 'Videos'));
		$this->assertTrue($this->settings->getBool(self::USER, 'download_podcast_episodes', false));
		$this->assertFalse($this->appConfig->hasKey(Application::APP_ID, 'music_folder_path_' . self::USER));
		$this->assertFalse($this->appConfig->hasKey(Application::APP_ID, 'videos_folder_path_' . self::USER));
		$this->assertFalse($this->appConfig->hasKey(Application::APP_ID, 'download_podcast_episodes_' . self::USER));
		$this->assertTrue($this->appConfig->hasKey(Application::APP_ID, self::APP_WIDE_KEY));
	}

	public function testMigrationKeepsAPreferenceTheUserAlreadySet(): void {
		$this->settings->setString(self::USER, 'music_folder_path', 'New/Music');
		$this->appConfig->setValueString(Application::APP_ID, 'music_folder_path_' . self::USER, 'Old/Music');

		$this->runMigration();

		$this->assertSame('New/Music', $this->settings->getString(self::USER, 'music_folder_path', 'Music'));
		$this->assertFalse($this->appConfig->hasKey(Application::APP_ID, 'music_folder_path_' . self::USER));
	}

	private function runMigration(): void {
		$migration = Server::get(Version1Date20261228000000::class);
		$migration->postSchemaChange($this->createMock(IOutput::class), fn () => null, []);
	}

	private function cleanUp(): void {
		$this->config->deleteAllUserValues(self::USER);
		$this->appConfig->deleteKey(Application::APP_ID, self::APP_WIDE_KEY);
		foreach (SettingsService::USER_KEYS as $name) {
			$this->appConfig->deleteKey(Application::APP_ID, $name . '_' . self::USER);
		}
	}
}
