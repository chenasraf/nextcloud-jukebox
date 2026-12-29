<?php

declare(strict_types=1);

namespace OCA\Jukebox\AppInfo;

use OCA\Jukebox\Capabilities;
use OCA\Jukebox\Listener\ShareeDeletedListener;
use OCA\Jukebox\Notification\Notifier;
use OCA\Jukebox\Search\JukeboxSearchProvider;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\User\Events\UserDeletedEvent;

class Application extends App implements IBootstrap {
	public const APP_ID = 'jukebox';
	public const PREFIX = 'jukebox_';
	public const DIST_DIR = '../dist';
	public const JS_DIR = self::DIST_DIR . '/js';
	public const CSS_DIR = self::DIST_DIR . '/css';

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	#[\Override]
	public function register(IRegistrationContext $context): void {
		include_once __DIR__ . '/../../vendor/autoload.php';
		$context->registerSearchProvider(JukeboxSearchProvider::class);
		$context->registerNotifierService(Notifier::class);
		$context->registerCapability(Capabilities::class);
		$context->registerEventListener(UserDeletedEvent::class, ShareeDeletedListener::class);
		$context->registerEventListener(GroupDeletedEvent::class, ShareeDeletedListener::class);
	}

	/**
	 * Resolve a Vite entry (e.g. `main.ts`, `style.css`) to its hashed file name,
	 * without extension, from the build manifest.
	 */
	public static function getViteEntryScript(string $entryName): string {
		$jsDir = realpath(__DIR__ . '/../' . Application::JS_DIR);
		if ($jsDir === false) {
			return '';
		}
		$manifestPath = dirname($jsDir) . '/.vite/manifest.json';

		if (!file_exists($manifestPath)) {
			return '';
		}

		/** @psalm-suppress ForbiddenCode The build manifest, a file in this app */
		$raw = file_get_contents($manifestPath);
		if ($raw === false) {
			return '';
		}
		$manifest = json_decode($raw, true);
		if (!is_array($manifest)) {
			return '';
		}

		$entry = $manifest[$entryName] ?? null;
		if (!is_array($entry)) {
			return '';
		}
		$manifestFile = $entry['file'] ?? null;
		if (!is_string($manifestFile)) {
			return '';
		}
		$fullPath = dirname($jsDir) . '/' . $manifestFile;

		if (!file_exists($fullPath)) {
			return '';
		}

		return pathinfo($manifestFile, PATHINFO_FILENAME);
	}

	public static function tableName(string $name): string {
		return Application::PREFIX . $name;
	}

	#[\Override]
	public function boot(IBootContext $context): void {
	}
}
