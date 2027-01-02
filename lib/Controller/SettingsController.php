<?php

declare(strict_types=1);

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\Service\SettingsService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Handles user-specific settings such as the music folder path.
 */
class SettingsController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private SettingsService $settings,
		private IUserSession $userSession,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Save user-specific settings
	 *
	 * @param array<string, mixed> $data The settings to change; others keep their value
	 * @return JSONResponse<Http::STATUS_OK|Http::STATUS_UNAUTHORIZED, array{status: string}, array{}>
	 *
	 * 200: Settings saved
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/settings')]
	public function saveSettings(array $data): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['status' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$uid = $user->getUID();

		// A value of the wrong type is ignored rather than stored
		foreach (['music_folder_path', 'podcast_download_path', 'audiobooks_folder_path', 'videos_folder_path'] as $key) {
			/** @var mixed $value */
			$value = $data[$key] ?? null;
			if (is_string($value)) {
				$this->settings->setString($uid, $key, $value);
			}
		}
		/** @var mixed $download */
		$download = $data['download_podcast_episodes'] ?? null;
		if (is_bool($download)) {
			$this->settings->setBool($uid, 'download_podcast_episodes', $download);
		}
		foreach (SettingsService::CHOICES as $key => $allowed) {
			/** @var mixed $value */
			$value = $data[$key] ?? null;
			if (is_string($value) && in_array($value, $allowed, true)) {
				$this->settings->setString($uid, $key, $value);
			}
		}
		/** @var mixed $navigation */
		$navigation = $data['navigation_order'] ?? null;
		if (is_string($navigation) && strlen($navigation) <= 1000
			&& preg_match(SettingsService::NAVIGATION_ORDER_PATTERN, $navigation) === 1) {
			$this->settings->setString($uid, 'navigation_order', $navigation);
		}

		return new JSONResponse(['status' => 'OK']);
	}

	/**
	 * Fetch all user-specific settings
	 *
	 * @return JSONResponse<Http::STATUS_OK, array<string, string|bool>, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED, array{}, array{}>
	 *
	 * 200: Current settings
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/settings')]
	public function getSettings(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		}

		$uid = $user->getUID();
		$result = [];

		$result['music_folder_path'] = $this->settings->getString($uid, 'music_folder_path', 'Music');
		$result['download_podcast_episodes'] = $this->settings->getBool($uid, 'download_podcast_episodes', false);
		$result['podcast_download_path'] = $this->settings->getString($uid, 'podcast_download_path', 'Podcasts');
		$result['audiobooks_folder_path'] = $this->settings->getString($uid, 'audiobooks_folder_path', 'Audiobooks');
		$result['videos_folder_path'] = $this->settings->getString($uid, 'videos_folder_path', 'Videos');
		foreach (SettingsService::CHOICES as $key => $allowed) {
			$result[$key] = $this->settings->getString($uid, $key, $allowed[0]);
		}
		// Empty means the default order
		$result['navigation_order'] = $this->settings->getString($uid, 'navigation_order', '');

		return new JSONResponse($result);
	}
}
