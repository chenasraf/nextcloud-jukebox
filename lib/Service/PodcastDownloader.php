<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\Db\PodcastEpisode;
use OCA\Jukebox\Db\PodcastEpisodeMapper;
use OCA\Jukebox\Db\PodcastSubscription;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Http\Client\IClientService;
use OCP\ITempManager;

/**
 * Keeps downloaded copies of podcast episodes in the user's files, in
 * `<podcast folder>/<podcast>/<date> <episode>.<ext>`.
 *
 * An episode remembers its copy by file id, so it's still found after the
 * file or its folder is renamed or moved.
 */
class PodcastDownloader {
	private const AUDIO_EXTENSIONS = ['mp3', 'm4a', 'm4b', 'aac', 'ogg', 'oga', 'opus', 'mp4', 'wav', 'flac'];
	private const TYPE_EXTENSIONS = [
		'audio/mpeg' => 'mp3',
		'audio/mp3' => 'mp3',
		'audio/mp4' => 'm4a',
		'audio/x-m4a' => 'm4a',
		'audio/aac' => 'aac',
		'audio/ogg' => 'ogg',
		'audio/opus' => 'opus',
		'audio/wav' => 'wav',
		'audio/x-wav' => 'wav',
		'audio/flac' => 'flac',
		'video/mp4' => 'mp4',
	];
	/** An hour-long episode at a high bitrate fits; a runaway response doesn't */
	private const MAX_BYTES = 1024 * 1024 * 1024;

	public function __construct(
		private IRootFolder $rootFolder,
		private IClientService $clientService,
		private ITempManager $tempManager,
		private SettingsService $settings,
		private PodcastEpisodeMapper $episodes,
	) {
	}

	/**
	 * The episode's downloaded copy, if it still exists
	 */
	public function localFile(PodcastEpisode $episode): ?File {
		$fileId = $episode->getDownloadFileId();
		if ($fileId === null) {
			return null;
		}
		$node = $this->rootFolder->getUserFolder((string)$episode->getUserId())->getFirstNodeById($fileId);
		if ($node instanceof File) {
			return $node;
		}
		// Deleted in Files: forget it, so it can be downloaded again
		$episode->setDownloadFileId(null);
		$this->episodes->update($episode);
		return null;
	}

	/**
	 * Download the episode into the user's podcast folder, or return the copy it has
	 *
	 * @throws \RuntimeException When the episode can't be downloaded or doesn't fit
	 */
	public function download(PodcastEpisode $episode, PodcastSubscription $subscription): File {
		$existing = $this->localFile($episode);
		if ($existing !== null) {
			return $existing;
		}

		$url = (string)$episode->getMediaUrl();
		$scheme = parse_url($url, PHP_URL_SCHEME);
		if (!in_array($scheme, ['http', 'https'], true)) {
			throw new \RuntimeException('The episode has no media address to download from');
		}

		$userId = (string)$episode->getUserId();
		$temp = $this->tempManager->getTemporaryFile('jukebox-episode');
		if ($temp === false) {
			throw new \RuntimeException('No room for a temporary file');
		}
		try {
			// Nextcloud's client refuses local network addresses, so a feed can't point it inside
			$response = $this->clientService->newClient()->get($url, [
				'sink' => $temp,
				'timeout' => 900,
				'headers' => ['User-Agent' => 'Nextcloud Jukebox'],
			]);
			$size = (int)filesize($temp);
			if ($size === 0) {
				throw new \RuntimeException('The download was empty');
			}
			if ($size > self::MAX_BYTES) {
				throw new \RuntimeException('The episode is too large to keep');
			}

			$folder = $this->podcastFolder($userId, $subscription);
			$free = $folder->getFreeSpace();
			// A negative value means the storage reports no limit
			if ($free >= 0 && $free < $size) {
				throw new \RuntimeException('Not enough space for the episode');
			}

			$contentType = strtolower(trim(explode(';', $response->getHeader('Content-Type'))[0]));
			$name = $this->fileName($episode, $url, $contentType, $folder);
			/** @psalm-suppress ForbiddenCode A local temporary file */
			$handle = fopen($temp, 'rb');
			if ($handle === false) {
				throw new \RuntimeException('Couldn’t read the download');
			}
			try {
				$file = $folder->newFile($name, $handle);
			} finally {
				// newFile may already have closed it
				/** @psalm-suppress RedundantCondition */
				if (is_resource($handle)) {
					fclose($handle);
				}
			}
		} catch (\RuntimeException $e) {
			throw $e;
		} catch (\Throwable $e) {
			throw new \RuntimeException('Downloading the episode failed: ' . $e->getMessage(), 0, $e);
		} finally {
			@unlink($temp);
		}

		$episode->setDownloadFileId($file->getId());
		$episode->setDownloadSkipped(false);
		$this->episodes->update($episode);
		return $file;
	}

	/**
	 * Delete the episode's downloaded copy
	 *
	 * @param bool $byListener The listener removed it, so automatic downloads won't bring it back
	 */
	public function remove(PodcastEpisode $episode, bool $byListener): void {
		$file = $this->localFile($episode);
		if ($file !== null) {
			$file->delete();
		}
		$episode->setDownloadFileId(null);
		if ($byListener) {
			$episode->setDownloadSkipped(true);
		}
		$this->episodes->update($episode);
	}

	private function podcastFolder(string $userId, PodcastSubscription $subscription): Folder {
		$folder = $this->rootFolder->getUserFolder($userId);
		$base = trim($this->settings->getString($userId, 'podcast_download_path', 'Podcasts'), '/');
		$segments = array_filter(explode('/', $base), fn (string $s) => $s !== '' && $s !== '.' && $s !== '..');
		$segments[] = self::safeName((string)$subscription->getTitle(), 'Podcast ' . $subscription->getId());
		foreach ($segments as $segment) {
			try {
				$node = $folder->get($segment);
			} catch (NotFoundException) {
				$node = $folder->newFolder($segment);
			}
			if (!($node instanceof Folder)) {
				throw new \RuntimeException('“' . $segment . '” in the podcast folder path is a file');
			}
			$folder = $node;
		}
		return $folder;
	}

	private function fileName(PodcastEpisode $episode, string $url, string $contentType, Folder $folder): string {
		$extension = strtolower(pathinfo((string)parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
		if (!in_array($extension, self::AUDIO_EXTENSIONS, true)) {
			$extension = self::TYPE_EXTENSIONS[$contentType] ?? 'mp3';
		}
		$date = $episode->getPubDate()?->format('Y-m-d');
		$title = self::safeName((string)$episode->getTitle(), 'Episode ' . $episode->getId());
		$base = $date !== null ? $date . ' ' . $title : $title;

		$name = $base . '.' . $extension;
		// Two episodes with the same date and title each get their own file
		if ($folder->nodeExists($name)) {
			$name = $base . ' (' . $episode->getId() . ').' . $extension;
		}
		return $name;
	}

	/**
	 * A name that's safe as one path segment on any storage
	 */
	public static function safeName(string $name, string $fallback): string {
		$name = (string)preg_replace('/\s+/u', ' ', $name);
		$name = (string)preg_replace('/[\x00-\x1f\x7f\/\\\\:*?"<>|]+/u', '-', $name);
		$name = trim($name, ' .-');
		if (mb_strlen($name) > 120) {
			$name = rtrim(mb_substr($name, 0, 120), ' .-');
		}
		return $name === '' ? $fallback : $name;
	}
}
