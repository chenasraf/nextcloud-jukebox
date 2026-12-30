<?php

declare(strict_types=1);

namespace OCA\Jukebox\Service;

use getID3;
use OCA\Jukebox\Db\Track;
use OCA\Jukebox\Db\TrackMapper;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Scans user folders for audio files and extracts metadata such as artist, album, and title.
 */
class MusicScannerService {
	public function __construct(
		private IRootFolder $rootFolder,
		private IUserManager $userManager,
		private LoggerInterface $logger,
		private SettingsService $settings,
		private TrackMapper $musicMapper,
		private ScanProgress $progress,
	) {
	}

	/**
	 * Scan the music folder of every user who has signed in at least once;
	 * users who never did have no files folder to scan.
	 */
	public function scanAllUsers(): void {
		$this->userManager->callForSeenUsers(function (IUser $user): void {
			$this->scanUserByUID($user->getUID());
		});
	}

	/**
	 * Scans the music directory for a specific user by UID.
	 *
	 * @param string $uid
	 * @return void
	 */
	public function scanUserByUID(string $uid): void {
		if (!$this->progress->begin($uid, ScanProgress::MUSIC)) {
			return;
		}

		// No transaction around the scan: on PostgreSQL one failed row aborts the
		// whole transaction, and every file after it would fail too.
		try {
			$userFolder = $this->rootFolder->getUserFolder($uid);
			$relativePath = $this->settings->getString($uid, 'music_folder_path', 'Music');

			try {
				$musicFolder = $userFolder->get($relativePath);
			} catch (NotFoundException) {
				$musicFolder = null;
			}
			if (!($musicFolder instanceof Folder)) {
				// The library mirrors the folder, so no folder means no tracks
				$this->logger->warning("Music folder '$relativePath' for user $uid does not exist or is not a folder.");
				$this->musicMapper->deleteMissing($uid, []);
				return;
			}

			$this->logger->info("Starting music scan for user '$uid' in folder '$relativePath'");
			$seenPaths = [];
			$this->traverseFolder($musicFolder, $uid, $seenPaths);

			// Only prune after a complete walk: an aborted scan must not drop tracks it never reached
			$removed = $this->musicMapper->deleteMissing($uid, $seenPaths);
			if ($removed > 0) {
				$this->logger->info("Removed $removed tracks whose files are gone for user '$uid'");
			}
		} catch (\Throwable $e) {
			$this->logger->error('Scan failed: ' . $e->getMessage());
		} finally {
			$this->progress->end($uid, ScanProgress::MUSIC);
		}
	}

	/**
	 * Recursively traverses a folder and processes audio files.
	 *
	 * @param Folder $folder
	 * @param string $uid
	 * @return void
	 */
	/**
	 * @param list<string> $seenPaths Collects the path of every audio file found
	 */
	private function traverseFolder(Folder $folder, string $uid, array &$seenPaths): void {
		$this->logger->info('Scanning folder: ' . $folder->getPath());

		foreach ($folder->getDirectoryListing() as $node) {
			if ($node instanceof File) {
				$mimeType = $node->getMimeType();
				if (str_starts_with($mimeType, 'audio/')) {
					$this->logger->info('Found audio file: ' . $node->getPath() . " (MIME: $mimeType)");
					$seenPaths[] = $node->getPath();
					$this->progress->beat($uid, ScanProgress::MUSIC);
					$this->processAudioFile($node, $uid);
				}
			} elseif ($node instanceof Folder) {
				$this->traverseFolder($node, $uid, $seenPaths);
			}
		}
	}

	/**
	 * Downloads an audio file, reads metadata, and processes it.
	 *
	 * @param File $file
	 * @param string $uid
	 * @return void
	 */
	private function processAudioFile(File $file, string $uid): void {
		$existing = $this->musicMapper->findByUserIdAndPath($uid, $file->getPath());
		if ($existing !== null && $existing->getMtime() === $file->getMTime()) {
			$this->logger->debug('Skipping unchanged audio file: ' . $file->getPath());
			return;
		}

		$this->logger->info('Processing audio file: ' . $file->getPath());

		$tempPath = tempnam(sys_get_temp_dir(), 'jukebox_');
		if ($tempPath === false) {
			$this->logger->error('Could not create temporary file for audio processing.');
			return;
		}

		$stream = $file->fopen('r');
		/** @psalm-suppress ForbiddenCode A local temporary file */
		$handle = fopen($tempPath, 'w');

		if ($stream === false || $handle === false) {
			$this->logger->error('Failed to open file stream or temp handle.');
			return;
		}

		stream_copy_to_stream($stream, $handle);
		fclose($stream);
		fclose($handle);

		$getID3 = new getID3();
		$info = $getID3->analyze($tempPath);
		unlink($tempPath);

		$this->saveMetadataToDatabase($uid, $file, $info, $existing);
	}

	/**
	 * Store a file's tags as its track
	 *
	 * @param array<array-key, mixed> $info getID3's analysis of the file
	 */
	private function saveMetadataToDatabase(string $userId, File $file, array $info, ?Track $existing): void {
		try {
			$path = $file->getPath();
			$mtime = $file->getMTime();

			$tags = new TrackTags($info);
			$title = $tags->text('title') ?? $file->getName();
			$trackArtist = $tags->text('artist') ?? '';
			$albumArtist = $tags->text('band', 'album_artist', 'albumartist', 'WM/AlbumArtist') ?? '';
			$album = $tags->text('album') ?? '';

			$media = $existing ?? new Track();

			$media->setUserId($userId);
			$media->setPath($path);
			$media->setMtime($mtime);
			$media->setTitle($title);
			$media->setArtist($trackArtist);
			$media->setAlbumArtist($albumArtist);
			$media->setAlbum($album);

			$media->setTrackNumber($tags->trackNumber());
			$media->setDiscNumber($tags->discNumber());
			$media->setReplaygainTrack($tags->replayGain('track'));
			$media->setReplaygainAlbum($tags->replayGain('album'));
			$media->setLyrics($tags->lyrics());
			$media->setDuration((int)($info['playtime_seconds'] ?? 0));
			$media->setGenre($tags->text('genre'));
			$media->setYear((int)($tags->text('year', 'date', 'creation_date') ?? 0));
			$audio = is_array($info['audio'] ?? null) ? $info['audio'] : [];
			$media->setBitrate(intdiv((int)($audio['bitrate'] ?? 0), 1000));
			$media->setCodec(is_string($audio['dataformat'] ?? null) ? $audio['dataformat'] : null);
			$art = $tags->picture();
			if ($art !== null) {
				$media->setAlbumArt($art);
			}

			/** @var mixed $sanitizedInfo */
			$sanitizedInfo = $this->sanitizeForJson($info);
			$rawData = json_encode($sanitizedInfo);
			if ($rawData !== false) {
				$media->setRawData($rawData);
			} else {
				$this->logger->warning("Failed to encode ID3 data for file '{$file->getPath()}'");
				if (json_last_error() !== JSON_ERROR_NONE) {
					$this->logger->warning('JSON encode error: ' . json_last_error_msg());
				}
			}

			if ($existing) {
				$this->musicMapper->update($media);
			} else {
				$this->musicMapper->insert($media);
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
