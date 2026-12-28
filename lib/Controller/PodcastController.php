<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\Cron\RefreshPodcastsJob;
use OCA\Jukebox\Db\PodcastEpisode;
use OCA\Jukebox\Db\PodcastEpisodeMapper;
use OCA\Jukebox\Db\PodcastEpisodePlay;
use OCA\Jukebox\Db\PodcastEpisodePlayMapper;
use OCA\Jukebox\Db\PodcastSubscription;
use OCA\Jukebox\Db\PodcastSubscriptionMapper;
use OCA\Jukebox\Http\DataUrlImage;
use OCA\Jukebox\Http\RangedFileResponse;
use OCA\Jukebox\ResponseDefinitions;
use OCA\Jukebox\Service\GpodderSyncService;
use OCA\Jukebox\Service\NextEpisodePicker;
use OCA\Jukebox\Service\PodcastFeedParserService;
use OCA\Jukebox\Service\PodcastRefresher;
use OCA\Jukebox\Service\SettingsService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\OCSController;
use OCP\BackgroundJob\IJobList;
use OCP\Files\File;
use OCP\Files\IMimeTypeDetector;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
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
	/** Seconds subscribing waits for the feed before leaving it to a queued check */
	private const SUBSCRIBE_FETCH_TIMEOUT = 8;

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
	 * @param string $url The podcast feed URL
	 * @return JSONResponse<Http::STATUS_CREATED|Http::STATUS_OK, array{subscription: JukeboxPodcastSubscription}, array{}>
	 *                                                                                                                      |JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED, array{error: string}, array{}>
	 *
	 * 201: Subscription created
	 * 200: Already subscribed
	 * 400: Invalid URL, or the feed could not be read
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

		$existing = $this->subMapper->findByUrl($userId, $url);

		$now = new \DateTime();

		if ($existing !== null) {
			if (!$existing->getSubscribed()) {
				$existing->setGpodderSyncedAt(null);
			}
			$existing->setSubscribed(true);
			$existing->setUpdated($now);
			$this->subMapper->update($existing);
			$this->sendToGpodder($existing);

			$this->logger->info('Podcast subscription updated', ['url' => $url, 'userId' => $userId]);
			return new JSONResponse(['subscription' => $this->subscriptionJson($existing)], Http::STATUS_OK);
		}

		try {
			$feed = $this->parser->parseSubscriptionMetadata($url);
		} catch (\RuntimeException $e) {
			$this->logger->error('Failed to parse podcast feed', [
				'url' => $url,
				'userId' => $userId,
				'error' => $e->getMessage(),
			]);
			return new JSONResponse(['error' => 'Failed to parse feed'], Http::STATUS_BAD_REQUEST);
		}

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
	 * Set the order a podcast's episodes are listed and played in
	 *
	 * @param int $id the subscription ID
	 * @param string $episodeOrder `newest` (newest first) or `oldest` (oldest first)
	 * @return JSONResponse<Http::STATUS_OK, array{episode_order: string}, array{}>
	 *                                                                              |JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{error: string}, array{}>
	 *
	 * 200: Order saved
	 * 400: Unknown order
	 * 401: Not signed in
	 * 404: No such subscription for this user
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/podcasts/subscriptions/{id}')]
	public function updateSubscription(int $id, string $episodeOrder): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}
		if (!in_array($episodeOrder, PodcastSubscription::ORDERS, true)) {
			return new JSONResponse(['error' => 'Unknown order'], Http::STATUS_BAD_REQUEST);
		}

		try {
			$subscription = $this->subMapper->find($user->getUID(), $id);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		$subscription->setEpisodeOrder($episodeOrder);
		$this->subMapper->update($subscription);

		return new JSONResponse(['episode_order' => $episodeOrder], Http::STATUS_OK);
	}

	/**
	 * Track a podcast playback action
	 *
	 * @param int $id Episode ID
	 * @param string $guid Episode GUID
	 * @param string $action e.g. "play", "pause", "complete"
	 * @param int $timestamp UNIX timestamp
	 * @param int|null $position Position in seconds
	 * @param int|null $total Duration in seconds
	 * @param string|null $device Device name or ID
	 *
	 * @return JSONResponse<Http::STATUS_OK|Http::STATUS_BAD_REQUEST, array{}, array{}>
	 *
	 * 200: Action logged
	 * 400: Invalid input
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

		if (!in_array($action, ['play', 'pause', 'complete', 'resume'], true)) {
			return new JSONResponse(['error' => 'Invalid action'], Http::STATUS_BAD_REQUEST);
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

		// The play is saved either way; an event that can't be sent now goes out with the next sync
		try {
			$this->gpodderSync->pushPlay($entry);
		} catch (\Throwable $e) {
			$this->logger->error('Could not send a listening event to gpoddersync', [
				'userId' => $user->getUID(), 'episode' => $guid, 'exception' => $e,
			]);
		}

		return new JSONResponse([], Http::STATUS_OK);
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
			$results[] = $this->episodeJson($ep, $this->coverUrl($sub), false, $plays[(string)$ep->getGuid()] ?? null);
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

		$sub = null;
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
		return array_values(array_map(function (PodcastEpisode $ep) use ($cover, $plays): array {
			$play = $plays[(string)$ep->getGuid()] ?? null;
			$played = $play !== null && $this->nextEpisodePicker->isFinished($ep, $play);
			return $this->episodeJson($ep, $cover, $played, $play);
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
		];
	}

	/**
	 * @return JukeboxPodcastEpisode
	 */
	private function episodeJson(PodcastEpisode $ep, ?string $cover, bool $played = false, ?PodcastEpisodePlay $lastPlay = null): array {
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
			'description' => $ep->getDescription(),
			'user_id' => $ep->getUserId(),
			'image' => $cover,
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
	 * @return StreamResponse<Http::STATUS_OK, mixed>
	 * @return StreamResponse<Http::STATUS_PARTIAL_CONTENT, mixed>
	 * @return JSONResponse<Http::STATUS_UNAUTHORIZED, array{ message: string }, array{}>
	 * @return JSONResponse<Http::STATUS_NOT_FOUND, array{ message: string }, array{}>
	 * @return JSONResponse<Http::STATUS_BAD_REQUEST, array{ message: string }, array{}>
	 * @return JSONResponse<Http::STATUS_INTERNAL_SERVER_ERROR, array{ message: string }, array{}>
	 *
	 * 200: Full content stream returned
	 * 206: Partial content stream returned
	 * 400: Invalid or missing media URL
	 * 401: User is not authenticated
	 * 404: Episode not found
	 * 500: Error occurred while streaming
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/podcasts/episodes/{id}/stream')]
	public function streamEpisode(
		int $id,
		?string $range = null,
	): Response {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new \OCP\AppFramework\Http\JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$episode = $this->epMapper->find($user->getUID(), $id);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			return new \OCP\AppFramework\Http\JSONResponse(['message' => 'Episode not found'], Http::STATUS_NOT_FOUND);
		}

		if ($this->settings->getBool($user->getUID(), 'download_podcast_episodes', false)) {
			return $this->downloadAndStreamLocal($user, $episode);
		}

		return $this->streamRemote($user, $episode);
	}

	/**
	 * @return Http\JSONResponse<int,array|object|stdClass|JsonSerializable,array<string,mixed>>
	 */
	private function streamRemote(IUser $user, PodcastEpisode $episode): JSONResponse {
		$url = $episode->getMediaUrl();
		if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) {
			return new \OCP\AppFramework\Http\JSONResponse(['message' => 'Invalid media URL'], Http::STATUS_BAD_REQUEST);
		}

		$rangeHeader = $this->request->getHeader('range');
		$headers = [];
		if ($rangeHeader !== null) {
			$headers[] = 'range: ' . $rangeHeader;
		}

		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
		curl_setopt($ch, CURLOPT_HEADER, true);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_BINARYTRANSFER, true);
		curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);

		$response = curl_exec($ch);
		$headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
		$statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if ($response === false || $headerSize === false) {
			$this->logger->error('Failed to stream podcast episode via cURL', [
				'userId' => $user->getUID(),
				'episodeId' => $episode->getId(),
			]);
			return new JSONResponse(['message' => 'Stream failed'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$headersText = substr($response, 0, $headerSize);
		$body = substr($response, $headerSize);

		$lines = explode("\r\n", $headersText);
		$statusLine = array_shift($lines);

		// Start clean output
		header_remove();
		foreach ($lines as $line) {
			if (stripos($line, 'Content-Type:') === 0
				|| stripos($line, 'Content-Range:') === 0
				|| stripos($line, 'Content-Length:') === 0
				|| stripos($line, 'Accept-Ranges:') === 0) {
				header($line, true);
			}
		}

		// Always allow browser cache
		header('Cache-Control: public, max-age=31536000');
		header('Content-Transfer-Encoding: binary');

		http_response_code($statusCode);
		echo $body;
		exit;
	}

	/**
	 * Stream a locally downloaded podcast episode.
	 * Downloads it if not available locally.
	 *
	 * @param IUser $user
	 * @param PodcastEpisode $episode
	 *
	 * @return RangedFileResponse|JSONResponse
	 */
	private function downloadAndStreamLocal(IUser $user, PodcastEpisode $episode): RangedFileResponse|JSONResponse {
		try {
			$path = $this->settings->getPodcastDownloadPath($user->getUID(), $episode->getSubscriptionId(), $episode->getId());
			$userFolder = $this->rootFolder->getUserFolder($user->getUID());

			// Check if file exists already
			if (!$userFolder->nodeExists($path)) {
				$mediaUrl = $episode->getMediaUrl();
				if (!$mediaUrl || !filter_var($mediaUrl, FILTER_VALIDATE_URL)) {
					return new JSONResponse(['message' => 'Invalid media URL'], Http::STATUS_BAD_REQUEST);
				}

				// Download to temporary stream
				$tempStream = fopen('php://temp', 'r+');
				$download = @fopen($mediaUrl, 'r');
				if (!$download) {
					return new JSONResponse(['message' => 'Failed to download episode'], Http::STATUS_BAD_GATEWAY);
				}
				stream_copy_to_stream($download, $tempStream);
				fclose($download);
				rewind($tempStream);

				// Ensure intermediate folders exist
				$segments = explode('/', $path);
				$fileName = array_pop($segments);
				$current = $userFolder;

				foreach ($segments as $segment) {
					if (!$current->nodeExists($segment)) {
						$current = $current->newFolder($segment);
					} else {
						$current = $current->get($segment);
					}
				}

				// Create and write the file via stream to preserve range support
				$file = $current->newFile($fileName);
				$streamWrapper = $file->fopen('w');
				stream_copy_to_stream($tempStream, $streamWrapper);
				fclose($streamWrapper);
				fclose($tempStream);

				$mimeType = $this->mimeTypeDetector->detect($file->getName());
				$this->logger->info('Streaming local podcast episode', [
					'filePath' => $file->getPath(),
					'fileName' => $file->getName(),
					'mimeType' => $mimeType,
				]);
				return new RangedFileResponse($file, $this->request->getHeader('range'), $mimeType);
			}

			// File already exists, stream it
			$file = $userFolder->get($path);
			if (!($file instanceof File)) {
				throw new NotFoundException();
			}

			$mimeType = $this->mimeTypeDetector->detect($file->getName());
			$this->logger->info('Streaming local podcast episode', [
				'filePath' => $file->getPath(),
				'fileName' => $file->getName(),
				'mimeType' => $mimeType,
			]);
			return new RangedFileResponse($file, $this->request->getHeader('range'), $mimeType);
		} catch (NotFoundException $e) {
			$this->logger->error('Local podcast file not found', [
				'userId' => $user->getUID(),
				'episodeId' => $episode->getId(),
				'exception' => $e,
			]);
			return new JSONResponse(['message' => 'Episode file not found'], Http::STATUS_NOT_FOUND);
		} catch (\Throwable $e) {
			$this->logger->error('Failed to stream or download podcast episode', [
				'userId' => $user->getUID(),
				'episodeId' => $episode->getId(),
				'exception' => $e,
			]);
			return new JSONResponse(['message' => 'Internal server error'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Get the last known playback position for a podcast episode
	 *
	 * @param int $id Episode ID
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{ position: int }, array{}>
	 * @return JSONResponse<Http::STATUS_UNAUTHORIZED, array{ message: string }, array{}>
	 * @return JSONResponse<Http::STATUS_NOT_FOUND, array{ message: string }, array{}>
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

		$position = $this->playMapper->getPositionForEpisode($user->getUID(), $id);

		return new JSONResponse(['position' => $position ?? 0]);
	}
}
