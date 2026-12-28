<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Listener;

use OCA\Jukebox\Db\PlaylistShare;
use OCA\Jukebox\Db\PlaylistShareMapper;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\User\Events\UserDeletedEvent;

/**
 * Drops playlist shares with a deleted user or group, so someone who later
 * gets the same id doesn't inherit them.
 *
 * @template-implements IEventListener<UserDeletedEvent|GroupDeletedEvent>
 */
class ShareeDeletedListener implements IEventListener {
	public function __construct(
		private PlaylistShareMapper $shares,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof UserDeletedEvent) {
			$this->shares->deleteFor(PlaylistShare::USER, $event->getUser()->getUID());
		} else {
			$this->shares->deleteFor(PlaylistShare::GROUP, $event->getGroup()->getGID());
		}
	}
}
