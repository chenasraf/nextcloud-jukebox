<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\AppInfo\Application;
use OCA\Jukebox\Db\PodcastEpisodeMapper;
use OCA\Jukebox\Db\PodcastSubscriptionMapper;
use OCP\IConfig;

/**
 * Per-user Jukebox settings, stored as the user's preferences so Nextcloud
 * removes them together with the account.
 */
class SettingsService {
	/** Every per-user setting Jukebox stores */
	public const USER_KEYS = [
		'music_folder_path',
		'videos_folder_path',
		'audiobooks_folder_path',
		'podcast_download_path',
		'download_podcast_episodes',
		'podcasts_layout',
		'podcasts_order',
		'music_transition',
		'crossfade_seconds',
		'replay_gain',
		'podcast_skip_back',
		'podcast_skip_forward',
		'audiobook_skip_back',
		'audiobook_skip_forward',
		'sort_albums',
		'sort_artists',
		'sort_artist',
		'sort_tracks',
		'sort_genres',
		'sort_genre',
		'sort_playlists',
		'sort_audiobooks',
		'sort_stations',
		'sort_videos',
		'sort_youtube',
		'sort_podcasts',
		'navigation_order',
	];

	/**
	 * The navigation's sections and the pages in each, as the listener dragged
	 * them: `section:page,page;section:page`. The web app drops names it doesn't
	 * know and puts back any it misses, so only the shape is checked here.
	 */
	public const NAVIGATION_ORDER_PATTERN = '/^(?:[a-z]+:[a-z]+(?:,[a-z]+)*(?:;|$))*$/';

	/**
	 * Settings that take one of a few values, the first being the default.
	 * The Podcasts page layout and order apply on wider screens; narrow ones
	 * always use one column.
	 */
	public const CHOICES = [
		'podcasts_layout' => ['columns', 'stacked'],
		'podcasts_order' => ['podcasts-first', 'episodes-first'],
		// How one song gives way to the next: straight on, or fading across
		'music_transition' => ['gapless', 'crossfade'],
		'crossfade_seconds' => ['4', '2', '6', '8', '12'],
		// Album gain keeps an album's own loud and quiet songs; it uses track gain where a song has no album gain
		'replay_gain' => ['album', 'track', 'off'],
		// Seconds the player's skip buttons jump, back and ahead, for each kind of spoken audio
		'podcast_skip_back' => ['15', '5', '10', '30', '45', '60'],
		'podcast_skip_forward' => ['30', '5', '10', '15', '45', '60'],
		'audiobook_skip_back' => ['15', '5', '10', '30', '45', '60'],
		'audiobook_skip_forward' => ['30', '5', '10', '15', '45', '60'],
		// The order each library page lists its items in; `sort_artist` and
		// `sort_genre` are the song lists on one artist's or one genre's page
		'sort_albums' => ['title', 'artist', 'year-newest', 'year-oldest', 'added'],
		'sort_artists' => ['name', 'tracks', 'added'],
		'sort_artist' => ['album', 'title', 'year-newest', 'year-oldest', 'added'],
		'sort_tracks' => ['artist', 'title', 'album', 'year-newest', 'year-oldest', 'added'],
		'sort_genres' => ['name', 'tracks'],
		'sort_genre' => ['artist', 'title', 'album', 'year-newest', 'year-oldest', 'added'],
		'sort_playlists' => ['name', 'updated', 'items'],
		'sort_audiobooks' => ['title', 'author', 'series'],
		'sort_stations' => ['name', 'country'],
		'sort_videos' => ['title', 'added', 'year-newest'],
		'sort_youtube' => ['newest', 'added', 'title', 'channel'],
		'sort_podcasts' => ['title', 'author'],
	];

	public function __construct(
		private IConfig $config,
		private PodcastSubscriptionMapper $subsMapper,
		private PodcastEpisodeMapper $epMapper,
	) {
	}

	public function setString(string $userId, string $name, string $value): void {
		$this->config->setUserValue($userId, Application::APP_ID, $name, $value);
	}

	public function getString(string $userId, string $name, string $default): string {
		return $this->config->getUserValue($userId, Application::APP_ID, $name, $default);
	}

	public function setBool(string $userId, string $name, bool $value): void {
		$this->config->setUserValue($userId, Application::APP_ID, $name, $value ? '1' : '0');
	}

	public function getBool(string $userId, string $name, bool $default): bool {
		$value = $this->config->getUserValue($userId, Application::APP_ID, $name, '');
		return $value === '' ? $default : $value === '1';
	}

	public function getPodcastDownloadPath(string $userId, int $subscriptionId, int $episodeId): string {
		$path = $this->getString($userId, 'podcast_download_path', 'Podcasts');
		$sub = $this->subsMapper->find($userId, $subscriptionId);
		$ep = $this->epMapper->find($userId, $episodeId);
		return rtrim($path, '/') . "/{$sub->getTitle()}/{$ep->getTitle()}.mp3";
	}
}
