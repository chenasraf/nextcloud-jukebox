<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\Cron\FetchPodcastDetailsJob;
use OCA\Jukebox\Cron\RefreshPodcastsJob;
use OCA\Jukebox\Db\PodcastEpisode;
use OCA\Jukebox\Db\PodcastEpisodeMapper;
use OCA\Jukebox\Db\PodcastEpisodePlay;
use OCA\Jukebox\Db\PodcastEpisodePlayMapper;
use OCA\Jukebox\Db\PodcastSubscription;
use OCA\Jukebox\Db\PodcastSubscriptionMapper;
use OCA\Jukebox\Http\DataUrlImage;
use OCA\Jukebox\Http\RangedFileResponse;
use OCA\Jukebox\Http\RemoteMedia;
use OCA\Jukebox\ResponseDefinitions;
use OCA\Jukebox\Service\GpodderSyncService;
use OCA\Jukebox\Service\NextEpisodePicker;
use OCA\Jukebox\Service\Opml;
use OCA\Jukebox\Service\PodcastChapters;
use OCA\Jukebox\Service\PodcastDownloader;
use OCA\Jukebox\Service\PodcastFeedError;
use OCA\Jukebox\Service\PodcastFeedParserService;
use OCA\Jukebox\Service\PodcastFeedResolver;
use OCA\Jukebox\Service\PodcastNotifications;
use OCA\Jukebox\Service\PodcastRefresher;
use OCA\Jukebox\Service\SettingsService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\RequestHeader;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\StreamResponse;
use OCP\AppFramework\OCSController;
use OCP\BackgroundJob\IJobList;
use OCP\Files\File;
use OCP\Files\IMimeTypeDetector;
use OCP\Files\IRootFolder;
use OCP\Http\Client\IClientService;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * @psalm-import-type JukeboxPodcastSubscription from ResponseDefinitions
 * @psalm-import-type JukeboxPodcastEpisode from ResponseDefinitions
 * @psalm-api The router calls the actions, so psalm sees no caller for them or the code they reach
 */
class PodcastController extends OCSController {
	/** How many downloads a podcast can keep; 0 keeps all */
	private const KEEP_LATEST_CHOICES = [0, 1, 3, 5, 10];
	/** Thousands of podcasts fit; anything bigger isn't a subscription list */
	private const OPML_MAX_BYTES = 2 * 1024 * 1024;

	/** Seconds subscribing waits for the feed before leaving it to a queued check */
	private const SUBSCRIBE_FETCH_TIMEOUT = 8;

	/** A progress report this soon after the latest play or resume belongs to the same listening */
	private const PROGRESS_MERGE_SECONDS = 60;

	public function __construct(
		string $appName,
		IRequest $request,
		private SettingsService $settings,
		private LoggerInterface $logger,
		private IUserSession $userSession,
		private PodcastSubscriptionMapper $subMapper,
		private PodcastFeedParserService $parser,
		private PodcastEpisodePlayMapper $playMapper,
		private PodcastEpisodeMapper $epMapper,
		private IJobList $jobList,
		private IRootFolder $rootFolder,
		private IMimeTypeDetector $mimeTypeDetector,
		private NextEpisodePicker $nextEpisodePicker,
		private IURLGenerator $urlGenerator,
		private GpodderSyncService $gpodderSync,
		private IDBConnection $db,
		private PodcastRefresher $refresher,
		private PodcastDownloader $downloader,
		private PodcastChapters $chapters,
		private IClientService $clientService,
		private PodcastNotifications $notifications,
		private PodcastFeedResolver $feedResolver,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Get all podcast subscriptions for the current user
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{subscriptions: list<JukeboxPodcastSubscription>}, array{}>
	 *                                                                                                        |JSONResponse<Http::STATUS_UNAUTHORIZED, array{error: string}, array{}>
	 *
	 * 200: Subscriptions listed
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/podcasts/subscriptions')]
	public function getSubscriptions(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}

		$subscriptions = $this->subMapper->findAllBySubscribed($user->getUID(), true);
		$data = array_values(array_map(fn (PodcastSubscription $s) => $this->subscriptionJson($s), $subscriptions));

		return new JSONResponse(['subscriptions' => $data], Http::STATUS_OK);
	}

	/**
	 * Subscribe to a podcast by URL
	 *
	 * Takes the podcast's feed, or a link people share for it: its page on Apple
	 * Podcasts or Overcast, or any page that names its feed (another podcast
	 * app's page, the podcast's website). The subscription keeps the feed's
	 * address.
	 *
	 * @param string $url The podcast's feed, or a page that links to it
	 * @return JSONResponse<Http::STATUS_CREATED|Http::STATUS_OK, array{subscription: JukeboxPodcastSubscription}, array{}>
	 *                                                                                                                      |JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED, array{error: string, reason?: string}, array{}>
	 *
	 * 201: Subscription created
	 * 200: Already subscribed
	 * 400: Invalid URL, or the feed could not be read; `reason` then says why, as `last_fetch_error_reason` does, or is `no_public_feed` for a podcast that plays only in Apple Podcasts
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/podcasts/subscriptions')]
	public function subscribe(string $url): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		$userId = $user->getUID();

		if (!filter_var($url, FILTER_VALIDATE_URL)) {
			$this->logger->error('Invalid podcast URL provided', ['url' => $url, 'userId' => $userId]);
			return new JSONResponse(['error' => 'Invalid URL'], Http::STATUS_BAD_REQUEST);
		}

		$fromDirectory = $this->feedResolver->fromDirectoryLink($url);
		if ($fromDirectory === false) {
			return new JSONResponse(['error' => 'No public feed', 'reason' => PodcastFeedError::NO_PUBLIC_FEED], Http::STATUS_BAD_REQUEST);
		}
		$url = $fromDirectory ?? $url;

		$existing = $this->resubscribe($userId, $url);
		if ($existing !== null) {
			return $existing;
		}

		try {
			$feed = $this->parser->parseSubscriptionMetadata($url);
		} catch (\RuntimeException $e) {
			// A web page rather than a feed: the feed it names, if it names one
			$found = PodcastFeedError::reason($e->getMessage()) === PodcastFeedError::NOT_A_FEED
				? $this->feedResolver->discover($url)
				: null;
			if ($found !== null && $found !== $url) {
				$url = $found;
				$existing = $this->resubscribe($userId, $url);
				if ($existing !== null) {
					return $existing;
				}
				try {
					$feed = $this->parser->parseSubscriptionMetadata($url);
				} catch (\RuntimeException $e) {
					return $this->feedFailure($url, $userId, $e);
				}
			} else {
				return $this->feedFailure($url, $userId, $e);
			}
		}

		$now = new \DateTime();
		$imageBase64 = $this->parser->fetchImageBase64($feed['imageUrl'] ?? '');

		$subscription = new PodcastSubscription();
		$subscription->setUrl($url);
		$subscription->setSubscribed(true);
		$subscription->setUpdated($now);
		$subscription->setUserId($userId);
		$subscription->setTitle($feed['title']);
		$subscription->setAuthor($feed['author']);
		$subscription->setDescription($feed['description']);
		$subscription->setImage($imageBase64);

		$this->subMapper->insert($subscription);
		$this->sendToGpodder($subscription);
		$this->logger->info('Podcast subscription created', ['url' => $url, 'userId' => $userId]);
		// Fetched now so the new podcast isn't empty; a slow feed is left to a queued check
		$this->refresher->refresh([$subscription], force: true, timeout: self::SUBSCRIBE_FETCH_TIMEOUT);
		if ($subscription->getLastFetchedAt() === null || $subscription->getLastFetchError() !== null) {
			$this->jobList->add(RefreshPodcastsJob::class, ['userId' => $userId, 'subscriptionId' => $subscription->getId()]);
		}
		return new JSONResponse(['subscription' => $this->subscriptionJson($subscription)], Http::STATUS_CREATED);
	}

	/**
	 * Subscribes again to a feed the user already has, or null when they don't
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{subscription: JukeboxPodcastSubscription}, array{}>|null
	 */
	private function resubscribe(string $userId, string $url): ?JSONResponse {
		$existing = $this->subMapper->findByUrl($userId, $url);
		if ($existing === null) {
			return null;
		}
		if (!$existing->getSubscribed()) {
			$existing->setGpodderSyncedAt(null);
		}
		$existing->setSubscribed(true);
		$existing->setUpdated(new \DateTime());
		$this->subMapper->update($existing);
		$this->sendToGpodder($existing);

		$this->logger->info('Podcast subscription updated', ['url' => $url, 'userId' => $userId]);
		return new JSONResponse(['subscription' => $this->subscriptionJson($existing)], Http::STATUS_OK);
	}

	/**
	 * @return JSONResponse<Http::STATUS_BAD_REQUEST, array{error: string, reason: string}, array{}>
	 */
	private function feedFailure(string $url, string $userId, \RuntimeException $e): JSONResponse {
		$this->logger->error('Failed to parse podcast feed', [
			'url' => $url,
			'userId' => $userId,
			'error' => $e->getMessage(),
		]);
		return new JSONResponse([
			'error' => 'Failed to parse feed',
			'reason' => PodcastFeedError::reason($e->getMessage()) ?? PodcastFeedError::OTHER,
		], Http::STATUS_BAD_REQUEST);
	}

	/**
	 * Subscribe to every podcast an OPML file lists
	 *
	 * Other podcast apps export their subscriptions as OPML files.
	 * Podcasts already subscribed to are left as they are. Each new one shows
	 * right away under the file's name for it; its details and episodes are
	 * read in the background.
	 *
	 * @param string $opml The OPML file's contents
	 * @return JSONResponse<Http::STATUS_OK, array{added: int, existing: int, subscriptions: list<JukeboxPodcastSubscription>}, array{}>
	 *                                                                                                                                   |JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED, array{error: string}, array{}>
	 *
	 * 200: Imported; `subscriptions` are the ones added
	 * 400: Not an OPML file, or it lists no feeds
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/podcasts/opml')]
	public function importOpml(string $opml): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		$userId = $user->getUID();
		if (strlen($opml) > self::OPML_MAX_BYTES) {
			return new JSONResponse(['error' => 'The file is too large'], Http::STATUS_BAD_REQUEST);
		}
		try {
			$feeds = Opml::parse($opml);
		} catch (\InvalidArgumentException) {
			return new JSONResponse(['error' => 'Not an OPML file'], Http::STATUS_BAD_REQUEST);
		}
		if ($feeds === []) {
			return new JSONResponse(['error' => 'The file lists no podcasts'], Http::STATUS_BAD_REQUEST);
		}

		$added = [];
		$existing = 0;
		foreach ($feeds as $feed) {
			$subscription = $this->subMapper->findByUrl($userId, $feed['url']);
			if ($subscription !== null && $subscription->getSubscribed()) {
				$existing++;
				continue;
			}
			if ($subscription === null) {
				$subscription = new PodcastSubscription();
				$subscription->setUrl($feed['url']);
				$subscription->setUserId($userId);
				$subscription->setTitle($feed['title'] ?? $feed['url']);
				$subscription->setSubscribed(true);
				$subscription->setUpdated(new \DateTime());
				$this->subMapper->insert($subscription);
			} else {
				$subscription->setSubscribed(true);
				$subscription->setGpodderSyncedAt(null);
				$subscription->setUpdated(new \DateTime());
				$this->subMapper->update($subscription);
			}
			$this->sendToGpodder($subscription);
			$added[] = $subscription;
		}

		if ($added !== []) {
			$this->jobList->add(FetchPodcastDetailsJob::class, [
				'userId' => $userId,
				'subscriptionIds' => array_map(fn (PodcastSubscription $s) => $s->getId(), $added),
			]);
		}
		return new JSONResponse([
			'added' => count($added),
			'existing' => $existing,
			'subscriptions' => array_map(fn (PodcastSubscription $s) => $this->subscriptionJson($s), $added),
		]);
	}

	/**
	 * Download your podcasts as an OPML file, to move them to another podcast app
	 *
	 * @return DataDownloadResponse<Http::STATUS_OK, 'text/x-opml', array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED, array{error: string}, array{}>
	 *
	 * 200: The OPML file
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/podcasts/opml')]
	public function exportOpml(): DataDownloadResponse|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		$feeds = array_values(array_map(fn (PodcastSubscription $s) => [
			'url' => (string)$s->getUrl(),
			'title' => $s->getTitle() !== '' ? $s->getTitle() : null,
		], $this->subMapper->findAllBySubscribed($user->getUID(), true)));
		usort($feeds, fn (array $a, array $b) => strcasecmp((string)$a['title'], (string)$b['title']));

		return new DataDownloadResponse(Opml::build($feeds, 'Jukebox podcasts'), 'podcasts.opml', 'text/x-opml');
	}

	/**
	 * Unsubscribe from a podcast
	 *
	 * Episodes and listening progress are kept, so subscribing to the same feed
	 * again picks up where it left off.
	 *
	 * @param int $id the subscription ID
	 * @return JSONResponse<Http::STATUS_OK, array{status: 'ok'}, array{}>
	 *                                                                     |JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: Unsubscribed
	 * 401: Not signed in
	 * 404: No such subscription for this user
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/podcasts/subscriptions/{id}')]
	public function unsubscribe(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$subscription = $this->subMapper->find($user->getUID(), $id);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		if ($subscription->getSubscribed()) {
			$subscription->setGpodderSyncedAt(null);
		}
		$subscription->setSubscribed(false);
		$subscription->setUpdated(new \DateTime());
		$this->subMapper->update($subscription);
		$this->sendToGpodder($subscription);

		return new JSONResponse(['status' => 'ok'], Http::STATUS_OK);
	}

	/**
	 * Change a podcast's settings; only the ones given change
	 *
	 * @param int $id the subscription ID
	 * @param string|null $episodeOrder `newest` (newest first) or `oldest` (oldest first)
	 * @param bool|null $autoDownload Download episodes published from now on by themselves
	 * @param int|null $keepLatest Remove played downloads past the newest this many: 1, 3, 5 or 10; 0 keeps all
	 * @param int|null $skipIntro Seconds an episode starts at the first time it plays, up to 600
	 * @param bool|null $notifyNewEpisodes Send a notification when new episodes come out
	 * @param bool|null $favorited Keep the podcast among your favorites
	 * @param bool|null $hidePlayed Leave played episodes out of the podcast's page
	 * @param list<string>|null $groups Your own groups for the podcast; an empty list takes it out of all of them
	 * @return JSONResponse<Http::STATUS_OK, JukeboxPodcastSubscription, array{}>
	 *                                                                            |JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: Settings saved; the podcast as it is now
	 * 400: A setting has a value it can't take
	 * 401: Not signed in
	 * 404: No such subscription for this user
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/podcasts/subscriptions/{id}')]
	public function updateSubscription(
		int $id,
		?string $episodeOrder = null,
		?bool $autoDownload = null,
		?int $keepLatest = null,
		?int $skipIntro = null,
		?bool $notifyNewEpisodes = null,
		?bool $favorited = null,
		?array $groups = null,
		?bool $hidePlayed = null,
	): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		if ($episodeOrder !== null && !in_array($episodeOrder, PodcastSubscription::ORDERS, true)) {
			return new JSONResponse(['error' => 'Unknown order'], Http::STATUS_BAD_REQUEST);
		}
		if ($keepLatest !== null && !in_array($keepLatest, self::KEEP_LATEST_CHOICES, true)) {
			return new JSONResponse(['error' => 'Keep 0, 1, 3, 5 or 10 episodes'], Http::STATUS_BAD_REQUEST);
		}
		if ($skipIntro !== null && ($skipIntro < 0 || $skipIntro > 600)) {
			return new JSONResponse(['error' => 'Skip between 0 and 600 seconds'], Http::STATUS_BAD_REQUEST);
		}

		try {
			$subscription = $this->subMapper->find($user->getUID(), $id);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		if ($episodeOrder !== null) {
			$subscription->setEpisodeOrder($episodeOrder);
		}
		if ($autoDownload !== null && $autoDownload !== ($subscription->getAutoDownloadSince() !== null)) {
			$subscription->setAutoDownloadSince($autoDownload ? time() : null);
		}
		if ($keepLatest !== null) {
			$subscription->setKeepLatest($keepLatest);
		}
		if ($skipIntro !== null) {
			$subscription->setSkipIntro($skipIntro);
		}
		if ($notifyNewEpisodes !== null) {
			$subscription->setNotifyNewEpisodes($notifyNewEpisodes);
		}
		if ($favorited !== null) {
			$subscription->setFavorited($favorited);
		}
		if ($hidePlayed !== null) {
			$subscription->setHidePlayed($hidePlayed);
		}
		if ($groups !== null) {
			$subscription->setGroups($groups);
		}
		$this->subMapper->update($subscription);

		return new JSONResponse($this->subscriptionJson($subscription), Http::STATUS_OK);
	}

	/**
	 * Download an episode into your podcast folder, to play it from your own files
	 *
	 * @param int $id Episode ID
	 * @return JSONResponse<Http::STATUS_OK, array{downloaded: bool}, array{}>
	 *                                                                         |JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND|Http::STATUS_BAD_GATEWAY, array{error: string}, array{}>
	 *
	 * 200: Downloaded
	 * 401: Not signed in
	 * 404: No such episode for this user
	 * 502: The episode couldn't be downloaded
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/podcasts/episodes/{id}/download')]
	public function downloadEpisode(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$episode = $this->epMapper->find($user->getUID(), $id);
			$subscription = $this->subMapper->find($user->getUID(), $episode->getSubscriptionId());
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		try {
			$this->downloader->download($episode, $subscription);
		} catch (\RuntimeException $e) {
			$this->logger->warning('Couldn’t download a podcast episode: ' . $e->getMessage(), ['episodeId' => $id]);
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_GATEWAY);
		}
		return new JSONResponse(['downloaded' => true]);
	}

	/**
	 * Delete an episode's downloaded copy; it streams from the podcast again
	 *
	 * @param int $id Episode ID
	 * @return JSONResponse<Http::STATUS_OK, array{downloaded: bool}, array{}>
	 *                                                                         |JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: Removed
	 * 401: Not signed in
	 * 404: No such episode for this user
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/podcasts/episodes/{id}/download')]
	public function removeEpisodeDownload(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$episode = $this->epMapper->find($user->getUID(), $id);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		$this->downloader->remove($episode, true);
		return new JSONResponse(['downloaded' => false]);
	}

	/**
	 * Track a podcast playback action
	 *
	 * @param int $id Episode ID
	 * @param string $guid Episode GUID
	 * @param string $action "play", "resume", "pause", "complete", or "progress" for where a playing episode is
	 * @param int $timestamp UNIX timestamp
	 * @param int|null $position Position in seconds
	 * @param int|null $total Duration in seconds
	 * @param string|null $device Device name or ID
	 *
	 * @return JSONResponse<Http::STATUS_OK|Http::STATUS_UNAUTHORIZED, array{}, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST, array{error: string}, array{}>
	 *
	 * 200: Action logged
	 * 400: Invalid input
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/podcasts/track')]
	public function trackAction(
		int $id,
		string $guid,
		string $action,
		int $timestamp,
		?int $position = null,
		?int $total = null,
		?string $device = null,
	): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		}

		if (!in_array($action, ['play', 'pause', 'complete', 'resume', 'progress'], true)) {
			return new JSONResponse(['error' => 'Invalid action'], Http::STATUS_BAD_REQUEST);
		}

		// The player reports progress every few seconds while it plays: that moves the
		// latest event of the same listening on, rather than adding a row each time
		if ($action === 'progress') {
			$latest = $this->playMapper->findLatestPlays($user->getUID(), [$guid])[$guid] ?? null;
			if ($latest !== null
				&& $latest->getDevice() === $device
				&& in_array($latest->getAction(), ['play', 'resume'], true)
				&& $timestamp - $latest->getTimestamp() <= self::PROGRESS_MERGE_SECONDS) {
				$latest->setPosition($position);
				$latest->setTotal($total);
				$latest->setTimestamp($timestamp);
				$latest->setGpodderSyncedAt(null);
				$this->playMapper->update($latest);
				$this->sendPlayToGpodder($latest, $user->getUID(), $guid);
				return new JSONResponse([], Http::STATUS_OK);
			}
			$action = 'play';
		}

		$entry = new PodcastEpisodePlay();
		$entry->setUserId($user->getUID());
		$entry->setEpisodeId($id);
		$entry->setEpisodeGuid($guid);
		$entry->setAction($action);
		$entry->setTimestamp($timestamp);
		$entry->setPosition($position);
		$entry->setTotal($total);
		$entry->setDevice($device);

		$this->playMapper->insert($entry);
		$this->sendPlayToGpodder($entry, $user->getUID(), $guid);

		return new JSONResponse([], Http::STATUS_OK);
	}

	/**
	 * The play is saved either way; an event that can't be sent now goes out with the next sync
	 */
	private function sendPlayToGpodder(PodcastEpisodePlay $play, string $userId, string $guid): void {
		try {
			$this->gpodderSync->pushPlay($play);
		} catch (\Throwable $e) {
			$this->logger->error('Could not send a listening event to gpoddersync', [
				'userId' => $userId, 'episode' => $guid, 'exception' => $e,
			]);
		}
	}

	/**
	 * Get the next episode of each podcast, following its episode order
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{episodes: list<JukeboxPodcastEpisode>}, array{}>
	 *                                                                                              |JSONResponse<Http::STATUS_UNAUTHORIZED, array{error: string}, array{}>
	 *
	 * 200: Next episodes listed, each with its podcast's cover
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/podcasts/next')]
	public function getNextEpisodes(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		$userId = $user->getUID();
		// What's next depends on what a phone app played since the last sync
		$this->gpodderSync->importRecentProgress($userId);

		$subs = $this->subMapper->findAllBySubscribed($userId, true);
		$results = [];

		foreach ($subs as $sub) {
			$episodes = array_values($this->epMapper->findBySubscription($userId, $sub->getId()));
			$plays = $this->playMapper->findLatestPlays(
				$userId,
				array_map(fn (PodcastEpisode $ep) => (string)$ep->getGuid(), $episodes),
			);
			$ep = $this->nextEpisodePicker->pick($episodes, $plays, $sub->getEpisodeOrder());
			if ($ep === null) {
				continue;
			}
			$results[] = $this->episodeJson($ep, $sub, $this->coverUrl($sub), false, $plays[(string)$ep->getGuid()] ?? null);
		}

		return new JSONResponse(['episodes' => $results], Http::STATUS_OK);
	}

	/**
	 * Get a single podcast subscription
	 *
	 * @param int $id the subscription ID
	 * @return JSONResponse<Http::STATUS_OK, array{subscription: JukeboxPodcastSubscription}, array{}>
	 *                                                                                                 |JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: Subscription found
	 * 401: Not signed in
	 * 404: Subscription not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/podcasts/subscriptions/{id}')]
	public function getSubscription(int $id): JSONResponse {
		$this->logger->debug('Fetching podcast subscription', ['id' => $id]);
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$sub = $this->subMapper->find($user->getUID(), $id);
			// Looking at the podcast is seeing its new episodes
			$this->notifications->dismiss($user->getUID(), $id);
			return new JSONResponse(['subscription' => $this->subscriptionJson($sub)], Http::STATUS_OK);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			$this->logger->error('Podcast subscription not found', ['id' => $id, 'userId' => $user->getUID()]);
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Get all episodes for a podcast subscription
	 *
	 * @param int $id the subscription ID
	 * @return JSONResponse<Http::STATUS_OK, array{episodes: list<JukeboxPodcastEpisode>}, array{}>
	 *                                                                                              |JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: Episodes listed, in the subscription's episode order
	 * 401: Not signed in
	 * 404: Subscription not found
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/podcasts/subscriptions/{id}/episodes')]
	public function getEpisodesForSubscription(int $id): JSONResponse {
		$this->logger->debug('Fetching podcast episodes for subscription', ['id' => $id]);
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		// Played and how far in, as a phone app left them since the last sync
		$this->gpodderSync->importRecentProgress($user->getUID());

		try {
			$sub = $this->subMapper->find($user->getUID(), $id);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			$this->logger->error('Podcast subscription not found', ['id' => $id, 'userId' => $user->getUID()]);
			return new JSONResponse(['error' => 'Subscription not found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(['episodes' => $this->episodesJson($user->getUID(), $sub)], Http::STATUS_OK);
	}

	/**
	 * A podcast's episodes as the API returns them, in its episode order
	 *
	 * @return list<JukeboxPodcastEpisode>
	 */
	private function episodesJson(string $userId, PodcastSubscription $sub): array {
		$episodes = $this->epMapper->findBySubscription($userId, $sub->getId());

		$direction = $sub->getEpisodeOrder() === PodcastSubscription::ORDER_OLDEST ? 1 : -1;
		usort($episodes, fn (PodcastEpisode $a, PodcastEpisode $b)
			=> $direction * (($a->getPubDate()?->getTimestamp() ?? 0) <=> ($b->getPubDate()?->getTimestamp() ?? 0))
		);

		$cover = $this->coverUrl($sub);
		$plays = $this->playMapper->findLatestPlays(
			$userId,
			array_values(array_map(fn (PodcastEpisode $ep) => (string)$ep->getGuid(), $episodes)),
		);
		return array_values(array_map(function (PodcastEpisode $ep) use ($sub, $cover, $plays): array {
			$play = $plays[(string)$ep->getGuid()] ?? null;
			$played = $play !== null && $this->nextEpisodePicker->isFinished($ep, $play);
			return $this->episodeJson($ep, $sub, $cover, $played, $play);
		}, $episodes));
	}

	/**
	 * Check a podcast's feed for new episodes now
	 *
	 * Skips the feed's hourly interval, but not a one-minute floor between
	 * checks. A feed that can't be read is reported in `last_fetch_error`, and
	 * the episodes already stored are returned.
	 *
	 * @param int $id the subscription ID
	 * @return JSONResponse<Http::STATUS_OK, array{subscription: JukeboxPodcastSubscription, episodes: list<JukeboxPodcastEpisode>}, array{}>
	 *                                                                                                                                        |JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: Checked (or checked within the last minute); the current state
	 * 401: Not signed in
	 * 404: No such subscription for this user
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/podcasts/subscriptions/{id}/refresh')]
	public function refreshSubscription(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$sub = $this->subMapper->find($user->getUID(), $id);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		$this->refresher->refresh([$sub], force: true);
		return new JSONResponse([
			'subscription' => $this->subscriptionJson($sub),
			'episodes' => $this->episodesJson($user->getUID(), $sub),
		]);
	}

	/**
	 * Check all of the user's podcasts for new episodes, in the background
	 *
	 * @return JSONResponse<Http::STATUS_ACCEPTED, array{queued: true}, array{}>
	 *                                                                           |JSONResponse<Http::STATUS_UNAUTHORIZED, array{error: string}, array{}>
	 *
	 * 202: The check is queued and runs with the next background jobs
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/podcasts/refresh')]
	public function refreshAll(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		$this->jobList->add(RefreshPodcastsJob::class, ['userId' => $user->getUID()]);
		return new JSONResponse(['queued' => true], Http::STATUS_ACCEPTED);
	}

	/**
	 * Mark an episode as played or unplayed, optionally with every older episode of its podcast
	 *
	 * A played episode gets a `complete` play at its full length; an unplayed
	 * one a play at position 0. Both are ordinary plays, so the next episode
	 * moves on and gPodder Sync receives them like any listening.
	 *
	 * @param int $id Episode ID
	 * @param bool $played Played (true) or unplayed (false)
	 * @param bool $upToHere Also mark every episode of the podcast published before this one
	 * @return JSONResponse<Http::STATUS_OK, array{changed: list<int>}, array{}>
	 *                                                                           |JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: The ids of the episodes whose state changed
	 * 401: Not signed in
	 * 404: No such episode for this user
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/podcasts/episodes/{id}/played')]
	public function markPlayed(int $id, bool $played, bool $upToHere = false): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		$userId = $user->getUID();
		try {
			$episode = $this->epMapper->find($userId, $id);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		$pubDate = $episode->getPubDate();
		$targets = $upToHere && $pubDate !== null
			? $this->epMapper->findPublishedUntil($userId, $episode->getSubscriptionId(), $pubDate)
			: [$episode];
		$latest = $this->playMapper->findLatestPlays(
			$userId,
			array_values(array_map(fn (PodcastEpisode $ep) => (string)$ep->getGuid(), $targets)),
		);

		$now = time();
		$inserted = [];
		$this->db->beginTransaction();
		try {
			foreach ($targets as $target) {
				$play = $latest[(string)$target->getGuid()] ?? null;
				$isPlayed = $play !== null && $this->nextEpisodePicker->isFinished($target, $play);
				$isUnplayed = $play === null || (!$isPlayed && ($play->getPosition() ?? 0) === 0);
				if ($played ? $isPlayed : $isUnplayed) {
					continue;
				}

				// Without a known length, 1 of 1 still counts as finished
				$total = $target->getDuration() ?? 1;
				$entry = new PodcastEpisodePlay();
				$entry->setUserId($userId);
				$entry->setEpisodeId($target->getId());
				$entry->setEpisodeGuid((string)$target->getGuid());
				$entry->setAction($played ? 'complete' : 'pause');
				$entry->setTimestamp($now);
				$entry->setPosition($played ? $total : 0);
				$entry->setTotal($total);
				$entry->setDevice('jukebox');
				$this->playMapper->insert($entry);
				$inserted[] = $entry;
			}
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}

		foreach ($inserted as $entry) {
			try {
				$this->gpodderSync->pushPlay($entry);
			} catch (\Throwable $e) {
				$this->logger->error('Could not send a played mark to gpoddersync', ['userId' => $userId, 'exception' => $e]);
			}
		}

		return new JSONResponse(['changed' => array_map(fn (PodcastEpisodePlay $p) => $p->getEpisodeId(), $inserted)]);
	}

	/**
	 * Get a podcast's cover image
	 *
	 * @param int $id the subscription ID
	 * @return DataDisplayResponse<Http::STATUS_OK, array{Content-Type: string}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: The cover image
	 * 401: Not signed in
	 * 404: No such subscription, or it has no usable cover
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/podcasts/subscriptions/{id}/cover')]
	public function cover(int $id): DataDisplayResponse|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$image = DataUrlImage::parse($this->subMapper->find($user->getUID(), $id)->getImage());
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			$image = null;
		}
		if ($image === null) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		$response = new DataDisplayResponse($image->bytes, Http::STATUS_OK, ['Content-Type' => $image->mime]);
		// The URL carries a version of the image, so a changed cover gets a new URL
		$response->cacheFor(7 * 24 * 3600, false, true);
		return $response;
	}

	/**
	 * Mirror a subscription change to gPodder Sync. The Jukebox change is
	 * already saved; if this fails it stays marked unsent and the next sync
	 * sends it, so the request still succeeds.
	 */
	private function sendToGpodder(PodcastSubscription $sub): void {
		try {
			$this->gpodderSync->pushSubscription($sub);
		} catch (\Throwable $e) {
			$this->logger->error('Could not send a subscription to gpoddersync', [
				'userId' => $sub->getUserId(), 'url' => $sub->getUrl(), 'exception' => $e,
			]);
		}
	}

	/**
	 * A subscription as the API returns it: the cover as a URL, not the image data
	 *
	 * @return JukeboxPodcastSubscription
	 */
	private function subscriptionJson(PodcastSubscription $sub): array {
		return [
			'id' => $sub->getId(),
			'subscription_id' => $sub->getSubscriptionId(),
			'title' => $sub->getTitle(),
			'author' => $sub->getAuthor(),
			'description' => $sub->getDescription(),
			'url' => $sub->getUrl(),
			'user_id' => $sub->getUserId(),
			'subscribed' => $sub->getSubscribed(),
			'image' => $this->coverUrl($sub),
			'updated' => $sub->getUpdated()?->format(DATE_ATOM),
			'episode_order' => $sub->getEpisodeOrder(),
			'last_fetched_at' => $sub->getLastFetchedAt(),
			'last_fetch_error' => $sub->getLastFetchError(),
			'last_fetch_error_reason' => PodcastFeedError::reason($sub->getLastFetchError()),
			'auto_download' => $sub->getAutoDownloadSince() !== null,
			'keep_latest' => $sub->getKeepLatest(),
			'skip_intro' => $sub->getSkipIntro(),
			'notify_new_episodes' => $sub->getNotifyNewEpisodes(),
			'favorited' => $sub->getFavorited(),
			'groups' => $sub->getGroups(),
			'hide_played' => $sub->getHidePlayed(),
		];
	}

	/**
	 * @return JukeboxPodcastEpisode
	 */
	private function episodeJson(PodcastEpisode $ep, PodcastSubscription $sub, ?string $cover, bool $played = false, ?PodcastEpisodePlay $lastPlay = null): array {
		return [
			'played' => $played,
			'position' => $lastPlay?->getPosition(),
			'last_played_at' => $lastPlay?->getTimestamp(),
			'id' => $ep->getId(),
			'action_id' => $ep->getActionId(),
			'subscription_id' => $ep->getSubscriptionId(),
			'title' => $ep->getTitle(),
			'guid' => $ep->getGuid(),
			'pub_date' => $ep->getPubDate()?->format(DATE_ATOM),
			'duration' => $ep->getDuration(),
			'media_url' => $ep->getMediaUrl(),
			// A text summary: the full notes come with the episode's details
			'description' => self::summary($ep->getDescription()),
			'user_id' => $ep->getUserId(),
			'image' => $cover,
			// So an episode in the queue can name its podcast without asking for it
			'podcast_title' => $sub->getTitle(),
			'downloaded' => $ep->getDownloadFileId() !== null,
		];
	}

	/** Versioned by the image itself, so a changed cover gets a new URL and skips the cache */
	private function coverUrl(PodcastSubscription $sub): ?string {
		$image = $sub->getImage();
		if ($image === null || $image === '') {
			return null;
		}
		return $this->urlGenerator->linkToOCSRouteAbsolute('jukebox.podcast.cover', ['id' => $sub->getId()])
			. '?v=' . substr(hash('xxh128', $image), 0, 12);
	}

	/**
	 * Stream a podcast episode
	 *
	 * @param int $id Episode ID
	 * @param string|null $range Optional HTTP Range header for seeking support
	 *
	 * @return StreamResponse<Http::STATUS_OK|Http::STATUS_PARTIAL_CONTENT|Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND|Http::STATUS_BAD_REQUEST, array{message: string}, array{}>
	 *
	 * 200: Full content stream returned
	 * 206: Partial content stream returned
	 * 416: The requested range is outside the file
	 * 400: Invalid or missing media URL
	 * 401: User is not authenticated
	 * 404: Episode not found
	 *
	 * @psalm-suppress UndefinedAttributeClass RequestHeader is from Nextcloud 32; older servers ignore it
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequestHeader(name: 'range', description: 'The part of the file to send, to seek or pick up where playback stopped')]
	#[ApiRoute(verb: 'GET', url: '/api/podcasts/episodes/{id}/stream')]
	public function streamEpisode(
		int $id,
		?string $range = null,
	): StreamResponse|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new \OCP\AppFramework\Http\JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$episode = $this->epMapper->find($user->getUID(), $id);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			return new \OCP\AppFramework\Http\JSONResponse(['message' => 'Episode not found'], Http::STATUS_NOT_FOUND);
		}

		$local = $this->downloader->localFile($episode) ?? $this->adoptEarlierDownload($user, $episode);
		if ($local === null && $this->settings->getBool($user->getUID(), 'download_podcast_episodes', false)) {
			try {
				$local = $this->downloader->download(
					$episode,
					$this->subMapper->find($user->getUID(), $episode->getSubscriptionId()),
				);
			} catch (\Throwable $e) {
				// Still playable from the podcast itself
				$this->logger->warning('Couldn’t download a podcast episode to play it: ' . $e->getMessage(), ['episodeId' => $id]);
			}
		}
		if ($local !== null) {
			return new RangedFileResponse($local, $this->request->getHeader('range'), $this->mimeTypeDetector->detect($local->getName()));
		}

		return $this->streamRemote($episode);
	}

	/**
	 * Relays the episode from the podcast's server, Range and all, as it arrives
	 *
	 * @return StreamResponse<Http::STATUS_OK|Http::STATUS_PARTIAL_CONTENT|Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST, array{message: string}, array{}>
	 */
	private function streamRemote(PodcastEpisode $episode): StreamResponse|JSONResponse {
		$url = $episode->getMediaUrl();
		if ($url === null || filter_var($url, FILTER_VALIDATE_URL) === false) {
			return new JSONResponse(['message' => 'Invalid media URL'], Http::STATUS_BAD_REQUEST);
		}
		$headers = ['User-Agent' => 'Nextcloud Jukebox'];
		$range = $this->request->getHeader('range');
		if ($range !== '') {
			$headers['Range'] = $range;
		}
		return new RemoteMedia($this->clientService, $this->logger, $url, $headers, fixedHeaders: ['Cache-Control' => 'public, max-age=31536000']);
	}

	/**
	 * A copy saved where downloads were kept by title, before episodes
	 * remembered their copy: remember it now, so it isn't downloaded twice
	 */
	private function adoptEarlierDownload(IUser $user, PodcastEpisode $episode): ?File {
		try {
			$path = $this->settings->getPodcastDownloadPath($user->getUID(), $episode->getSubscriptionId(), $episode->getId());
			$node = $this->rootFolder->getUserFolder($user->getUID())->get($path);
		} catch (\Throwable) {
			return null;
		}
		if (!($node instanceof File)) {
			return null;
		}
		$episode->setDownloadFileId($node->getId());
		$this->epMapper->update($episode);
		return $node;
	}

	/**
	 * An episode's full show notes and its chapters
	 *
	 * @param int $id Episode ID
	 * @return JSONResponse<Http::STATUS_OK, array{notes: ?string, chapters: list<array{start: float, title: string, image: ?string, url: ?string}>}, array{}>
	 *                                                                                                                                                         |JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: Show notes (HTML as the feed has it; sanitize before showing) and chapters, in order; chapter images point at this app
	 * 401: Not signed in
	 * 404: No such episode for this user
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/podcasts/episodes/{id}/details')]
	public function episodeDetails(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$episode = $this->epMapper->find($user->getUID(), $id);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		$chapters = [];
		foreach ($this->chapters->forEpisode($episode) as $index => $chapter) {
			if ($chapter['image'] !== null) {
				// Remote images are blocked by Nextcloud's content policy, so they come through Jukebox
				$chapter['image'] = $this->urlGenerator->linkToOCSRouteAbsolute('jukebox.podcast.chapterImage', ['id' => $id, 'index' => $index])
					. '?v=' . substr(hash('xxh128', $chapter['image']), 0, 12);
			}
			$chapters[] = $chapter;
		}
		return new JSONResponse(['notes' => $episode->getDescription(), 'chapters' => $chapters]);
	}

	/**
	 * A chapter's image
	 *
	 * @param int $id Episode ID
	 * @param int $index The chapter's place in the episode's chapters
	 * @return DataDisplayResponse<Http::STATUS_OK, array{Content-Type: string}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND|Http::STATUS_BAD_GATEWAY, array{error: string}, array{}>
	 *
	 * 200: The image
	 * 401: Not signed in
	 * 404: No such episode, chapter or image
	 * 502: The image couldn't be fetched
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/podcasts/episodes/{id}/chapters/{index}/image')]
	public function chapterImage(int $id, int $index): DataDisplayResponse|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$episode = $this->epMapper->find($user->getUID(), $id);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		$url = $this->chapters->forEpisode($episode)[$index]['image'] ?? null;
		if ($url === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		try {
			$response = $this->clientService->newClient()->get($url, ['timeout' => 10, 'headers' => ['User-Agent' => 'Nextcloud Jukebox']]);
			$type = strtolower(trim(explode(';', $response->getHeader('Content-Type'))[0]));
			$body = $response->getBody();
			if (is_resource($body)) {
				$body = stream_get_contents($body, PodcastChapters::MAX_IMAGE_BYTES + 1);
			}
			// Typed string on older Nextcloud, string|null on newer
			$bytes = is_string($body) ? $body : '';
		} catch (\Throwable $e) {
			return new JSONResponse(['error' => 'Couldn’t fetch the image'], Http::STATUS_BAD_GATEWAY);
		}
		// Only images, so a chapter can't make Jukebox serve a page as its own
		if (!in_array($type, PodcastChapters::IMAGE_TYPES, true) || strlen($bytes) > PodcastChapters::MAX_IMAGE_BYTES) {
			return new JSONResponse(['error' => 'Not an image'], Http::STATUS_BAD_GATEWAY);
		}
		$image = new DataDisplayResponse($bytes, Http::STATUS_OK, ['Content-Type' => $type]);
		$image->cacheFor(7 * 24 * 3600, false, true);
		return $image;
	}

	/**
	 * Get the last known playback position for a podcast episode
	 *
	 * @param int $id Episode ID
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{position: int}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: Playback position returned
	 * 401: User not authenticated
	 * 404: Episode not found
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/podcasts/episodes/{id}/position')]
	public function getEpisodePosition(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		// Picks up where a phone app left it, if that's more recent than here
		$this->gpodderSync->importRecentProgress($user->getUID());
		$position = $this->playMapper->getPositionForEpisode($user->getUID(), $id);
		if ($position === null || $position <= 0) {
			$position = $this->introSkip($user->getUID(), $id);
		}

		return new JSONResponse(['position' => $position]);
	}

	/**
	 * Where an episode that hasn't been started begins: past the podcast's
	 * intro, unless the episode is shorter than that
	 */
	private function introSkip(string $userId, int $episodeId): int {
		try {
			$episode = $this->epMapper->find($userId, $episodeId);
			$skip = $this->subMapper->find($userId, $episode->getSubscriptionId())->getSkipIntro();
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			return 0;
		}
		$duration = $episode->getDuration();
		return $duration !== null && $duration > 0 && $skip >= $duration ? 0 : $skip;
	}

	/** Show notes as a few lines of plain text */
	private static function summary(?string $html): ?string {
		if ($html === null || $html === '') {
			return $html;
		}
		$text = html_entity_decode(strip_tags((string)preg_replace('/<(br|\/p|\/li|\/h\d)\b[^>]*>/i', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$text = trim((string)preg_replace('/\s+/u', ' ', $text));
		return mb_strlen($text) > 400 ? rtrim(mb_substr($text, 0, 400)) . '…' : $text;
	}
}
