<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\Db\PodcastEpisode;
use OCA\Jukebox\Db\PodcastEpisodePlay;
use OCA\Jukebox\Db\PodcastSubscription;

/**
 * Which episode of a podcast to offer next:
 *
 * 1. the most recently played episode that is not finished;
 * 2. newest first: the newest unfinished episode;
 * 3. oldest first: the first unfinished episode after the one played last, or
 *    from the start when none has been played.
 */
final class NextEpisodePicker {
	/** Past this share of an episode it counts as finished; outros and ads end most shows early */
	public const FINISHED_AT = 0.98;

	/**
	 * @param list<PodcastEpisode> $episodes
	 * @param array<string, PodcastEpisodePlay> $latestPlays The latest play of each episode, by GUID
	 */
	public function pick(array $episodes, array $latestPlays, string $order): ?PodcastEpisode {
		$inProgress = null;
		$inProgressAt = -1;
		foreach ($episodes as $episode) {
			$play = $latestPlays[(string)$episode->getGuid()] ?? null;
			if ($play !== null && !$this->isFinished($episode, $play) && ($play->getPosition() ?? 0) > 0 && $play->getTimestamp() > $inProgressAt) {
				$inProgress = $episode;
				$inProgressAt = $play->getTimestamp();
			}
		}
		if ($inProgress !== null) {
			return $inProgress;
		}

		$sorted = $episodes;
		usort($sorted, fn (PodcastEpisode $a, PodcastEpisode $b) => self::published($a) <=> self::published($b));
		if ($order === PodcastSubscription::ORDER_NEWEST) {
			$sorted = array_reverse($sorted);
			return $this->firstUnfinished($sorted, $latestPlays);
		}

		// Only episodes actually listened to anchor the order; one marked unplayed has position 0
		$start = 0;
		$lastPlayedAt = -1;
		foreach ($sorted as $index => $episode) {
			$play = $latestPlays[(string)$episode->getGuid()] ?? null;
			if ($play !== null && ($play->getPosition() ?? 0) > 0 && $play->getTimestamp() > $lastPlayedAt) {
				$lastPlayedAt = $play->getTimestamp();
				$start = $index + 1;
			}
		}
		return $this->firstUnfinished(array_slice($sorted, $start), $latestPlays);
	}

	/**
	 * @param list<PodcastEpisode> $episodes
	 * @param array<string, PodcastEpisodePlay> $latestPlays
	 */
	private function firstUnfinished(array $episodes, array $latestPlays): ?PodcastEpisode {
		foreach ($episodes as $episode) {
			$play = $latestPlays[(string)$episode->getGuid()] ?? null;
			if ($play === null || !$this->isFinished($episode, $play)) {
				return $episode;
			}
		}
		return null;
	}

	/**
	 * Whether the play reaches FINISHED_AT of the episode. A play without a known
	 * length never counts as finished.
	 */
	public function isFinished(PodcastEpisode $episode, PodcastEpisodePlay $play): bool {
		$total = $play->getTotal();
		$duration = $total !== null && $total > 0 ? $total : $episode->getDuration();
		if ($duration === null || $duration <= 0) {
			return false;
		}
		return ($play->getPosition() ?? 0) / $duration >= self::FINISHED_AT;
	}

	private static function published(PodcastEpisode $episode): int {
		return $episode->getPubDate()?->getTimestamp() ?? 0;
	}
}
