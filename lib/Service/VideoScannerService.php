<?php

declare(strict_types=1);

namespace OCA\Jukebox\Service;

use getID3;
use OCA\Jukebox\Db\Video;
use OCA\Jukebox\Db\VideoMapper;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Scans user folders for video files and extracts metadata such as title, duration, and video properties.
 */
class VideoScannerService {
	public function __construct(
		private IRootFolder $rootFolder,
		private IUserManager $userManager,
		private LoggerInterface $logger,
		private SettingsService $settings,
		private VideoMapper $videoMapper,
		private ScanProgress $progress,
	) {
	}

	/**
	 * Scan the video folder of every user who has signed in at least once;
	 * users who never did have no files folder to scan.
	 */
	public function scanAllUsers(): void {
		$this->userManager->callForSeenUsers(function (IUser $user): void {
			$this->scanUserByUID($user->getUID());
		});
	}

	/**
	 * Scans the video directory for a specific user by UID.
	 *
	 * @param string $uid
	 * @return void
	 */
	public function scanUserByUID(string $uid): void {
		if (!$this->progress->begin($uid, ScanProgress::VIDEOS)) {
			return;
		}

		// No transaction around the scan: on PostgreSQL one failed row aborts the
		// whole transaction, and every file after it would fail too.
		try {
			$userFolder = $this->rootFolder->getUserFolder($uid);
			$relativePath = $this->settings->getString($uid, 'videos_folder_path', 'Videos');

			try {
				$videoFolder = $userFolder->get($relativePath);
			} catch (NotFoundException) {
				$videoFolder = null;
			}
			if (!($videoFolder instanceof Folder)) {
				// The library mirrors the folder, so no folder means no videos
				$this->logger->warning("Video folder '$relativePath' for user $uid does not exist or is not a folder.");
				$this->videoMapper->deleteMissing($uid, []);
				return;
			}

			$this->logger->info("Starting video scan for user '$uid' in folder '$relativePath'");
			$seenPaths = [];
			$this->traverseFolder($videoFolder, $uid, $seenPaths);

			// Only prune after a complete walk: an aborted scan must not drop videos it never reached
			$removed = $this->videoMapper->deleteMissing($uid, $seenPaths);
			if ($removed > 0) {
				$this->logger->info("Removed $removed videos whose files are gone for user '$uid'");
			}
		} catch (\Throwable $e) {
			$this->logger->error('Scan failed: ' . $e->getMessage());
		} finally {
			$this->progress->end($uid, ScanProgress::VIDEOS);
		}
	}

	/**
	 * Recursively traverses a folder and processes video files.
	 *
	 * @param Folder $folder
	 * @param string $uid
	 * @return void
	 */
	/**
	 * @param list<string> $seenPaths Collects the path of every video file found
	 */
	private function traverseFolder(Folder $folder, string $uid, array &$seenPaths): void {
		$this->logger->info('Scanning folder: ' . $folder->getPath());

		foreach ($folder->getDirectoryListing() as $node) {
			if ($node instanceof File) {
				$mimeType = $node->getMimeType();
				if (str_starts_with($mimeType, 'video/')) {
					$this->logger->info('Found video file: ' . $node->getPath() . " (MIME: $mimeType)");
					$seenPaths[] = $node->getPath();
					$this->progress->beat($uid, ScanProgress::VIDEOS);
					$this->processVideoFile($node, $uid);
				}
			} elseif ($node instanceof Folder) {
				$this->traverseFolder($node, $uid, $seenPaths);
			}
		}
	}

	/**
	 * Reads metadata from a video file without copying it.
	 *
	 * @param File $file
	 * @param string $uid
	 * @return void
	 */
	private function processVideoFile(File $file, string $uid): void {
		$path = $file->getPath();
		$mtime = $file->getMTime();

		// Check if video already exists in database
		$existing = $this->videoMapper->findByUserIdAndPath($uid, $path);
		if ($existing !== null && $existing->getMtime() === $mtime) {
			// File hasn't been modified, skip processing
			$this->logger->debug('Skipping unchanged video file: ' . $path);
			return;
		}

		$this->logger->info('Processing video file: ' . $path);

		// Get the actual filesystem path for local storage
		$storage = $file->getStorage();
		$internalPath = $file->getInternalPath();
		$localPath = $storage->getLocalFile($internalPath);

		if ($localPath === false || !file_exists($localPath)) {
			$this->logger->error('Could not get local path for file: ' . $path);
			return;
		}

		$this->logger->debug('Analyzing video at local path: ' . $localPath);

		$getID3 = new getID3();
		$info = $getID3->analyze($localPath);

		$this->saveMetadataToDatabase($uid, $file, $info, $existing);
	}

	/**
	 * Save video metadata to database.
	 *
	 * @param string $userId
	 * @param File $file
	 * @param array $info
	 * @param Video|null $existing
	 * @return void
	 */
	private function saveMetadataToDatabase(string $userId, File $file, array $info, ?Video $existing): void {
		try {
			$path = $file->getPath();
			$mtime = $file->getMTime();

			// Extract title from metadata tags, or use filename without extension
			$fileName = $file->getName();
			$fileNameWithoutExt = pathinfo($fileName, PATHINFO_FILENAME);

			$tags = new TrackTags($info);
			$title = $tags->text('title') ?? $fileNameWithoutExt;

			// Use existing video entity or create new one
			$video = $existing ?? new Video();

			$video->setUserId($userId);
			$video->setPath($path);
			$video->setMtime($mtime);
			$video->setTitle($title);
			$episode = EpisodeName::parse($path);
			$video->setSeries($episode === null ? null : mb_substr($episode['series'], 0, 255));
			$video->setSeasonNumber($episode['season'] ?? null);
			$video->setEpisodeNumber($episode['episode'] ?? null);
			$video->setEpisodeTitle($episode === null || $episode['title'] === null ? null : mb_substr($episode['title'], 0, 255));

			$video->setDuration((int)($info['playtime_seconds'] ?? 0));
			$video->setGenre($tags->text('genre'));
			$video->setYear((int)($tags->text('year', 'creation_date', 'date') ?? 0));
			$video->setBitrate(intdiv((int)($info['bitrate'] ?? 0), 1000));

			$stream = is_array($info['video'] ?? null) ? $info['video'] : [];
			$audio = is_array($info['audio'] ?? null) ? $info['audio'] : [];
			$video->setWidth((int)($stream['resolution_x'] ?? 0));
			$video->setHeight((int)($stream['resolution_y'] ?? 0));
			$video->setVideoCodec(is_string($stream['dataformat'] ?? null) ? $stream['dataformat'] : null);
			$video->setAudioCodec(is_string($audio['dataformat'] ?? null) ? $audio['dataformat'] : null);
			$video->setFramerate((float)($stream['frame_rate'] ?? 0));

			$thumbnail = $tags->picture();
			if ($thumbnail !== null) {
				$video->setThumbnail($thumbnail);
			}

			/** @var mixed $sanitizedInfo */
			$sanitizedInfo = $this->sanitizeForJson($info);
			$rawData = json_encode($sanitizedInfo);
			if ($rawData !== false) {
				$video->setRawData($rawData);
			} else {
				$this->logger->warning("Failed to encode metadata for file '{$file->getPath()}'");
				if (json_last_error() !== JSON_ERROR_NONE) {
					$this->logger->warning('JSON encode error: ' . json_last_error_msg());
				}
			}

			if ($existing) {
				$this->videoMapper->update($video);
			} else {
				$this->videoMapper->insert($video);
			}

			$this->logger->info("Saved metadata for '$path'");
		} catch (\Throwable $e) {
			$this->logger->error("Failed to save metadata for file '{$file->getPath()}': " . $e->getMessage());
		}
	}

	private function sanitizeForJson(mixed $data, int $depth = 0): string|int|float|bool|array|null {
		if ($depth > 30) {
			return '**depth limit exceeded**';
		}

		if (is_resource($data)) {
			return '**resource**';
		}

		if (is_object($data)) {
			if (method_exists($data, '__toString')) {
				return (string)$data;
			}
			return '**object**';
		}

		if (is_array($data)) {
			$sanitized = [];
			/** @var mixed $value */
			foreach ($data as $key => $value) {
				if (
					$key === 'data'
					&& is_string($value)
					&& isset($data['picturetype']) // heuristic for image
				) {
					$sanitized[$key] = '**binary data**'; // avoid large base64 strings in JSON
				} else {
					$sanitized[$key] = $this->sanitizeForJson($value, $depth + 1);
				}
			}
			return $sanitized;
		}

		if (is_string($data)) {
			// Convert broken encodings to valid UTF-8 using iconv with translit
			if (!mb_check_encoding($data, 'UTF-8')) {
				$converted = @iconv('ISO-8859-1', 'UTF-8//IGNORE', $data);
				return $converted !== false ? $converted : '**invalid string**';
			}
		}

		return is_scalar($data) ? $data : null;
	}
}
