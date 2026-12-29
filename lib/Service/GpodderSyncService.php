<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\AppInfo\Application;
use OCA\Jukebox\Db\GpodderPodcastEpisodeAction;
use OCA\Jukebox\Db\GpodderPodcastEpisodeActionMapper;
use OCA\Jukebox\Db\GpodderPodcastSubscription;
use OCA\Jukebox\Db\GpodderPodcastSubscriptionMapper;
use OCA\Jukebox\Db\PodcastEpisodeMapper;
use OCA\Jukebox\Db\PodcastEpisodePlay;
use OCA\Jukebox\Db\PodcastEpisodePlayMapper;
use OCA\Jukebox\Db\PodcastSubscription;
use OCA\Jukebox\Db\PodcastSubscriptionMapper;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Brings subscriptions and listening progress from the gPodder Sync app
 * (which phone apps like AntennaPod sync with) into Jukebox.
 *
 * Reads gpoddersync's tables directly. Each user keeps two markers, how far
 * subscriptions and episode actions have been imported, and a marker only
 * moves past rows that were handled. A failed query, or progress for a podcast
 * whose episodes aren't fetched yet, leaves it in place, so a later run picks
 * up from there with no manual step.
 */
class GpodderSyncService {
	/** @var list<PodcastSubscription> Created by the running import, feeds not fetched yet */
	private array $created = [];

	public const SUBSCRIPTIONS_MARKER = 'gpodder_subscriptions_marker';
	public const ACTIONS_MARKER = 'gpodder_actions_marker';
	/** Seconds between play/resume updates sent for one episode: the player reports every 5 */
	public const SEND_INTERVAL = 4;

	public function __construct(
		private LoggerInterface $logger,
		private IAppManager $appManager,
		private IUserManager $userManager,
		private IConfig $config,
		private ITimeFactory $time,
		private PodcastSubscriptionMapper $subMapper,
		private PodcastEpisodeMapper $epMapper,
		private PodcastEpisodePlayMapper $epPlayMapper,
		private PodcastFeedParserService $parser,
		private PodcastSubscriptionWriterService $subWriter,
		private PodcastEpisodeWriterService $epWriter,
		private GpodderPodcastEpisodeActionMapper $gpEpActionMapper,
		private GpodderPodcastSubscriptionMapper $gpSubMapper,
	) {
	}

	/**
	 * Whether gpoddersync is enabled, for one user when given
	 */
	public function isAvailable(?IUser $user = null): bool {
		return $this->appManager->isEnabledForUser('gpoddersync', $user);
	}

	/**
	 * Sync every user who has gpoddersync enabled. One user's failure never
	 * stops the others.
	 */
	public function syncAllUsers(bool $full = false): void {
		$this->userManager->callForSeenUsers(function (IUser $user) use ($full): void {
			if (!$this->isAvailable($user)) {
				return;
			}
			try {
				$this->syncUser($user->getUID(), $full);
			} catch (\Throwable $e) {
				$this->logger->error('gPodder sync failed for user', ['userId' => $user->getUID(), 'exception' => $e]);
			}
		});
	}

	/**
	 * Import one user's subscription changes, then their listening progress.
	 *
	 * @param bool $full Ignore the markers and look at every row; duplicates are still skipped
	 */
	public function syncUser(string $userId, bool $full = false): GpodderSyncResult {
		// Sent first, so a change made in Jukebox isn't undone by an older phone row
		$subscriptionsSent = $this->pushPendingSubscriptions($userId);
		$playsSent = $this->pushPendingPlays($userId);
		$subscriptionsChanged = $this->syncSubscriptions($userId, $full);
		[$imported, $deferred] = $this->syncEpisodeActions($userId, $full);
		return new GpodderSyncResult($subscriptionsChanged, $imported, $deferred, $subscriptionsSent, $playsSent);
	}

	/**
	 * Send a listening event to gpoddersync as a `play` action, so phone apps
	 * resume where it stopped. A completed episode reports its full length.
	 *
	 * @param bool $throttle Hold back play/resume updates within SEND_INTERVAL
	 *                       of the last one sent for the episode; the catch-up sends them later.
	 *                       Pause and complete always go out.
	 * @return bool Whether it was sent
	 * @throws \Throwable When gpoddersync's table can't be written; the event
	 *                    stays unsent for the next sync
	 */
	public function pushPlay(PodcastEpisodePlay $play, bool $throttle = true): bool {
		$userId = $play->getUserId();
		if ($play->getDevice() === 'gpodder' || !$this->isAvailable($this->userManager->get($userId))) {
			return false;
		}

		$now = $this->time->getTime();
		$action = strtolower($play->getAction());
		if ($throttle
			&& !in_array($action, ['pause', 'complete'], true)
			&& $this->epPlayMapper->wasSentToGpodderSince($userId, $play->getEpisodeGuid(), $now - self::SEND_INTERVAL)) {
			return false;
		}

		$episode = $this->epMapper->find($userId, $play->getEpisodeId());
		$sub = $this->subMapper->find($userId, $episode->getSubscriptionId());
		$total = $play->getTotal() ?? $episode->getDuration() ?? -1;
		$position = $action === 'complete' && $total > 0 ? $total : ($play->getPosition() ?? -1);

		// Not written over newer progress from a phone; there's nothing left to send either way
		$this->gpEpActionMapper->upsertAction(
			$userId,
			(string)$sub->getUrl(),
			(string)$episode->getMediaUrl(),
			$episode->getGuid(),
			'play',
			-1,
			$position,
			$total,
			$play->getTimestamp(),
		);
		$play->setGpodderSyncedAt($now);
		$this->epPlayMapper->update($play);
		return true;
	}

	/**
	 * Send the newest unsent event of each episode; older ones are only marked
	 * sent, since resuming needs the latest position alone.
	 *
	 * @return int Events sent
	 */
	private function pushPendingPlays(string $userId): int {
		if (!$this->isAvailable($this->userManager->get($userId))) {
			return 0;
		}
		try {
			$pending = $this->epPlayMapper->findGpodderUnsent($userId);
		} catch (\Throwable $e) {
			$this->logger->error('Could not list listening events to send to gpoddersync', ['userId' => $userId, 'exception' => $e]);
			return 0;
		}

		$sent = 0;
		$latestSeen = [];
		foreach ($pending as $play) {
			$guid = $play->getEpisodeGuid();
			try {
				// Held back while newer progress for the episode went out, or came in from a
				// phone: sending it now would take gpodder back to an older place
				if (isset($latestSeen[$guid])
					|| $this->epPlayMapper->hasNewerSynced($userId, $guid, $play->getTimestamp(), $play->getId())) {
					$latestSeen[$guid] = true;
					$play->setGpodderSyncedAt($this->time->getTime());
					$this->epPlayMapper->update($play);
					continue;
				}
				$latestSeen[$guid] = true;
				if ($this->pushPlay($play, throttle: false)) {
					$sent++;
				}
			} catch (\Throwable $e) {
				$this->logger->error('Could not send a listening event to gpoddersync', [
					'userId' => $userId, 'episode' => $guid, 'table' => 'gpodder_episode_action', 'exception' => $e,
				]);
			}
		}
		return $sent;
	}

	/**
	 * Bring in listening progress phone apps sent since the last import, so an
	 * episode opened or played in Jukebox starts where the phone left it rather
	 * than waiting for the background sync. Reads only rows past the user's
	 * marker; failures are logged and left to the background sync.
	 */
	public function importRecentProgress(string $userId): void {
		if (!$this->isAvailable($this->userManager->get($userId))) {
			return;
		}
		try {
			$this->syncEpisodeActions($userId, false);
		} catch (\Throwable $e) {
			$this->logger->warning('Could not import recent gpoddersync progress', ['userId' => $userId, 'exception' => $e]);
		}
	}

	/**
	 * Send a subscription's subscribed state to gpoddersync, linking the two.
	 * Does nothing when gpoddersync isn't enabled for its user.
	 *
	 * @throws \Throwable When gpoddersync's table can't be written; the
	 *                    subscription stays unsent for the next sync
	 */
	public function pushSubscription(PodcastSubscription $sub): void {
		$userId = (string)$sub->getUserId();
		if (!$this->isAvailable($this->userManager->get($userId))) {
			return;
		}

		$url = (string)$sub->getUrl();
		// An unsubscribed feed gpodder never had has nothing to remove there
		if ($sub->getSubscribed() || $this->gpSubMapper->hasUrl($userId, $url)) {
			$now = $this->time->getTime();
			$gpodderId = $this->gpSubMapper->upsert($userId, $url, $sub->getSubscribed(), gmdate('Y-m-d H:i:s', $now));
			$sub->setSubscriptionId($gpodderId);
		}
		$sub->setGpodderSyncedAt($this->time->getTime());
		$this->subMapper->update($sub);
	}

	/**
	 * @return int Subscriptions sent
	 */
	private function pushPendingSubscriptions(string $userId): int {
		try {
			$pending = $this->subMapper->findGpodderUnsent($userId);
		} catch (\Throwable $e) {
			$this->logger->error('Could not list subscriptions to send to gpoddersync', ['userId' => $userId, 'exception' => $e]);
			return 0;
		}

		$sent = 0;
		foreach ($pending as $sub) {
			try {
				$this->pushSubscription($sub);
				$sent++;
			} catch (\Throwable $e) {
				$this->logger->error('Could not send a subscription to gpoddersync', [
					'userId' => $userId, 'url' => $sub->getUrl(), 'table' => 'gpodder_subscriptions', 'exception' => $e,
				]);
			}
		}
		return $sent;
	}

	private function syncSubscriptions(string $userId, bool $full): int {
		$marker = $full ? '' : $this->getMarker($userId, self::SUBSCRIPTIONS_MARKER);
		try {
			$rows = $this->gpSubMapper->findChangedSince($userId, $marker === '' ? null : $marker);
		} catch (\Throwable $e) {
			$this->logger->error('Could not read gpoddersync subscriptions', [
				'userId' => $userId, 'table' => 'gpodder_subscriptions', 'exception' => $e,
			]);
			return 0;
		}

		$changed = 0;
		$advanceTo = null;
		$blocked = false;
		foreach ($rows as $row) {
			try {
				if ($this->applySubscription($userId, $row)) {
					$changed++;
				}
				if (!$blocked) {
					$advanceTo = $row->getUpdated();
				}
			} catch (\Throwable $e) {
				$blocked = true;
				$this->logger->warning('Could not import a gpoddersync subscription', [
					'userId' => $userId, 'url' => $row->getUrl(), 'exception' => $e,
				]);
			}
		}

		if ($advanceTo !== null && $advanceTo !== '') {
			$this->setMarker($userId, self::SUBSCRIPTIONS_MARKER, $advanceTo);
		}
		$this->fetchCreated();
		return $changed;
	}

	/**
	 * Fetches the feeds of the subscriptions this run created, so progress for
	 * their episodes can be imported in the same run. They're all created
	 * first: fetching dozens of feeds takes minutes, and until then the
	 * Podcasts page would list only some of them.
	 */
	private function fetchCreated(): void {
		$created = $this->created;
		$this->created = [];
		foreach ($created as $sub) {
			$userId = (string)$sub->getUserId();
			$url = (string)$sub->getUrl();
			try {
				$this->subWriter->fetchSubscriptionMetadata($sub);
				$this->epWriter->storeEpisodes($userId, $sub, $this->parser->parseEpisodes($url));
				$sub->setLastFetchError(null);
			} catch (\Throwable $e) {
				// The regular feed checks try again; the error says why meanwhile
				$this->logger->warning('Could not fetch a podcast feed from gpoddersync', [
					'userId' => $userId, 'url' => $url, 'exception' => $e,
				]);
				$sub->setLastFetchError(mb_substr($e->getMessage(), 0, 500));
			}
			$sub->setLastFetchedAt($this->time->getTime());
			try {
				$this->subMapper->update($sub);
			} catch (\Throwable $e) {
				$this->logger->warning('Could not save a podcast feed check', ['userId' => $userId, 'url' => $url, 'exception' => $e]);
			}
		}
	}

	/**
	 * Follow gpodder's subscribed flag: subscribe, re-subscribe or link the
	 * Jukebox subscription for the same feed, or unsubscribe it.
	 *
	 * @return bool Whether anything changed
	 */
	private function applySubscription(string $userId, GpodderPodcastSubscription $row): bool {
		$gpodderId = $row->getId();
		$sub = $this->findJukeboxSubscription($userId, $gpodderId, $row->getUrl());

		// Changes that come from gpodder are already there: mark them sent so they don't echo back
		if (!$row->getSubscribed()) {
			if ($sub === null || !$sub->getSubscribed()) {
				return false;
			}
			$sub->setSubscribed(false);
			$sub->setSubscriptionId($gpodderId);
			$sub->setGpodderSyncedAt($this->time->getTime());
			$this->subMapper->update($sub);
			return true;
		}

		if ($sub === null) {
			$this->createSubscription($userId, $gpodderId, $row->getUrl());
			return true;
		}

		$changed = false;
		if ($sub->getSubscriptionId() !== $gpodderId) {
			$sub->setSubscriptionId($gpodderId);
			$changed = true;
		}
		if (!$sub->getSubscribed()) {
			$sub->setSubscribed(true);
			$changed = true;
		}
		if ($changed) {
			$sub->setGpodderSyncedAt($this->time->getTime());
			$this->subMapper->update($sub);
		}
		return $changed;
	}

	private function findJukeboxSubscription(string $userId, int $gpodderId, string $url): ?PodcastSubscription {
		try {
			return $this->subMapper->findByGpodderId($userId, $gpodderId);
		} catch (DoesNotExistException) {
			return $this->subMapper->findByUrl($userId, $url);
		}
	}

	/**
	 * Its feed is fetched once every new subscription of the run exists
	 */
	private function createSubscription(string $userId, int $gpodderId, string $url): void {
		$sub = new PodcastSubscription();
		$sub->setUserId($userId);
		$sub->setSubscriptionId($gpodderId);
		$sub->setUrl($url);
		$sub->setTitle('');
		$sub->setSubscribed(true);
		$sub->setUpdated(new \DateTime('@' . $this->time->getTime()));
		$sub->setGpodderSyncedAt($this->time->getTime());
		$this->created[] = $this->subMapper->insert($sub);
	}

	/**
	 * @return array{0: int, 1: int} Actions imported, and actions waiting for their podcast's episodes
	 */
	private function syncEpisodeActions(string $userId, bool $full): array {
		$marker = $full ? 0 : (int)$this->getMarker($userId, self::ACTIONS_MARKER);
		try {
			$rows = $this->gpEpActionMapper->findSince($userId, $marker);
		} catch (\Throwable $e) {
			$this->logger->error('Could not read gpoddersync episode actions', [
				'userId' => $userId, 'table' => 'gpodder_episode_action', 'exception' => $e,
			]);
			return [0, 0];
		}
		if ($rows === []) {
			return [0, 0];
		}

		$subsByUrl = [];
		foreach ($this->subMapper->findAll($userId) as $sub) {
			$subsByUrl[(string)$sub->getUrl()] = $sub;
		}

		$imported = 0;
		$deferred = 0;
		$advanceTo = null;
		$blocked = false;
		foreach ($rows as $row) {
			try {
				$outcome = $this->applyAction($userId, $row, $subsByUrl[$row->getPodcast()] ?? null);
			} catch (\Throwable $e) {
				$this->logger->warning('Could not import a gpoddersync episode action', [
					'userId' => $userId, 'episode' => $row->getEpisode(), 'exception' => $e,
				]);
				$outcome = 'retry';
			}

			if ($outcome === 'retry') {
				$blocked = true;
				$deferred++;
				continue;
			}
			if ($outcome === 'imported') {
				$imported++;
			}
			if (!$blocked) {
				$advanceTo = $row->getTimestampEpoch();
			}
		}

		if ($advanceTo !== null) {
			$this->setMarker($userId, self::ACTIONS_MARKER, (string)$advanceTo);
		}
		return [$imported, $deferred];
	}

	/**
	 * IUserConfig replaces these IConfig methods from Nextcloud 33, but the app
	 * also runs on versions without it.
	 *
	 * @psalm-suppress DeprecatedMethod
	 */
	private function getMarker(string $userId, string $key): string {
		return $this->config->getUserValue($userId, Application::APP_ID, $key, '');
	}

	/**
	 * @psalm-suppress DeprecatedMethod
	 */
	private function setMarker(string $userId, string $key, string $value): void {
		$this->config->setUserValue($userId, Application::APP_ID, $key, $value);
	}

	/**
	 * @return 'imported'|'skipped'|'retry' `retry` when the podcast's episodes
	 *                                      aren't in Jukebox yet, so the action can't be matched today
	 */
	private function applyAction(string $userId, GpodderPodcastEpisodeAction $row, ?PodcastSubscription $sub): string {
		if ($sub === null) {
			return 'skipped';
		}

		$episode = $this->epMapper->findByGuidOrMediaUrl($userId, $row->getGuid(), $row->getEpisode());
		if ($episode === null) {
			return $this->epMapper->hasEpisodes($userId, $sub->getId()) ? 'skipped' : 'retry';
		}

		// Matched on Jukebox's GUID, so a row Jukebox wrote back to gpodder isn't imported again
		$guid = (string)$episode->getGuid();
		if ($this->epPlayMapper->findGpodderExistingMatch($userId, $guid, $row->getTimestampEpoch()) !== null) {
			return 'skipped';
		}

		$play = new PodcastEpisodePlay();
		$play->setUserId($userId);
		$play->setEpisodeId($episode->getId());
		$play->setEpisodeGuid($guid);
		$play->setAction(strtolower($row->getAction()));
		$play->setPosition($row->getPosition());
		$play->setTotal($row->getTotal());
		$play->setTimestamp($row->getTimestampEpoch());
		$play->setDevice('gpodder');
		// It came from gpodder, so there's nothing to send back
		$play->setGpodderSyncedAt($this->time->getTime());
		$this->epPlayMapper->insert($play);
		return 'imported';
	}
}
