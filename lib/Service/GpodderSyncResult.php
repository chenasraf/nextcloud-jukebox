<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

/**
 * What one user's gPodder sync did.
 */
final class GpodderSyncResult {
	public function __construct(
		public readonly int $subscriptionsChanged,
		public readonly int $actionsImported,
		/** Progress for podcasts whose episodes aren't in Jukebox yet; tried again next run */
		public readonly int $actionsDeferred,
		/** Jukebox subscription changes sent to gpoddersync */
		public readonly int $subscriptionsSent = 0,
		/** Jukebox listening events sent to gpoddersync */
		public readonly int $playsSent = 0,
	) {
	}
}
