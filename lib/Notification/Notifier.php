<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Notification;

use OCA\Jukebox\AppInfo\Application;
use OCA\Jukebox\Service\PodcastNotifications;
use OCA\Jukebox\Service\YouTubeNotifications;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\Notification\UnknownNotificationException;

/**
 * Turns Jukebox's notifications into text in the listener's language.
 */
class Notifier implements INotifier {
	public function __construct(
		private IFactory $l10nFactory,
		private IURLGenerator $urlGenerator,
	) {
	}

	#[\Override]
	public function getID(): string {
		return Application::APP_ID;
	}

	#[\Override]
	public function getName(): string {
		return $this->l10nFactory->get(Application::APP_ID)->t('Jukebox');
	}

	/**
	 * Nextcloud 30 asks for UnknownNotificationException; 29 has only its parent
	 *
	 * @psalm-suppress UndefinedClass Missing on Nextcloud 29, where class_exists is false
	 * @psalm-suppress MixedReturnStatement The same: Nextcloud 29 can't tell what it is
	 */
	private static function unknown(): \InvalidArgumentException {
		return class_exists(UnknownNotificationException::class)
			? new UnknownNotificationException()
			: new \InvalidArgumentException();
	}

	#[\Override]
	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== Application::APP_ID) {
			throw self::unknown();
		}
		return match ($notification->getSubject()) {
			PodcastNotifications::SUBJECT_NEW_EPISODES => $this->newEpisodes($notification, $languageCode),
			YouTubeNotifications::SUBJECT_NEW_VIDEOS => $this->newVideos($notification, $languageCode),
			default => throw self::unknown(),
		};
	}

	private function newVideos(INotification $notification, string $languageCode): INotification {
		$l = $this->l10nFactory->get(Application::APP_ID, $languageCode);
		$params = $notification->getSubjectParameters();
		$channel = (string)($params['channel'] ?? '');
		$video = (string)($params['video'] ?? '');
		$count = (int)($params['count'] ?? 1);

		$notification->setParsedSubject($count === 1
			? $l->t('New video from %1$s', [$channel])
			: $l->n('%n new video from %1$s', '%n new videos from %1$s', $count, [$channel]));
		$notification->setParsedMessage($count === 1
			? $video
			: $l->t('Newest: %1$s', [$video]));
		// Opens the newest video
		$notification->setLink($this->urlGenerator->linkToRouteAbsolute('jukebox.page.index')
			. 'youtube/' . (int)($params['videoId'] ?? 0));
		$notification->setIcon($this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg')));
		return $notification;
	}

	private function newEpisodes(INotification $notification, string $languageCode): INotification {
		$l = $this->l10nFactory->get(Application::APP_ID, $languageCode);
		$params = $notification->getSubjectParameters();
		$podcast = (string)($params['podcast'] ?? '');
		$episode = (string)($params['episode'] ?? '');
		$count = (int)($params['count'] ?? 1);

		$notification->setParsedSubject($count === 1
			? $l->t('New episode of %1$s', [$podcast])
			: $l->n('%n new episode of %1$s', '%n new episodes of %1$s', $count, [$podcast]));
		$notification->setParsedMessage($count === 1
			? $episode
			: $l->t('Newest: %1$s', [$episode]));
		$notification->setLink($this->urlGenerator->linkToRouteAbsolute('jukebox.page.index')
			. 'podcasts/' . (int)($params['subscriptionId'] ?? 0));
		$notification->setIcon($this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg')));
		return $notification;
	}
}
