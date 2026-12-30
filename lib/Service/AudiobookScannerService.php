<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use getID3;
use getid3_lib;
use OCA\Jukebox\Db\Book;
use OCA\Jukebox\Db\BookChapter;
use OCA\Jukebox\Db\BookChapterMapper;
use OCA\Jukebox\Db\BookMapper;
use OCA\Jukebox\Db\JukeboxEntity;
use OCA\Jukebox\Db\JukeboxEntityMapper;
use OCA\Jukebox\Service\Audiobook\AudiobookGrouper;
use OCA\Jukebox\Service\Audiobook\BookDraft;
use OCA\Jukebox\Service\Audiobook\Mp4Chapters;
use OCA\Jukebox\Service\Audiobook\ScannedAudioFile;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Keeps each user's audiobooks in sync with their audiobooks folder.
 *
 * @psalm-type Id3Info = array{
 *   comments?: array<string, list<string|int|float|array{data?: string}>>,
 *   quicktime?: array{chapters?: list<array{timestamp?: float|int, title?: string}>},
 *   playtime_seconds?: float|int,
 * }
 */
class AudiobookScannerService {
	private const AUDIO_EXTENSIONS = ['m4b', 'm4a', 'mp3', 'ogg', 'oga', 'opus', 'flac', 'aac', 'wav', 'wma'];

	public function __construct(
		private IRootFolder $rootFolder,
		private IUserManager $userManager,
		private LoggerInterface $logger,
		private SettingsService $settings,
		private BookMapper $books,
		private BookChapterMapper $chapters,
		private JukeboxEntityMapper $entities,
		private AudiobookGrouper $grouper,
		private Mp4Chapters $mp4Chapters,
		private ITimeFactory $time,
		private ScanProgress $progress,
	) {
	}

	/**
	 * Scan the audiobooks folder of every user who has signed in at least once.
	 */
	public function scanAllUsers(): void {
		$this->userManager->callForSeenUsers(function (IUser $user): void {
			$this->scanUserByUID($user->getUID());
		});
	}

	public function scanUserByUID(string $uid): void {
		if (!$this->progress->begin($uid, ScanProgress::AUDIOBOOKS)) {
			return;
		}

		try {
			$relativePath = $this->settings->getString($uid, 'audiobooks_folder_path', 'Audiobooks');
			try {
				$root = $this->rootFolder->getUserFolder($uid)->get($relativePath);
			} catch (NotFoundException) {
				$root = null;
			}
			if (!($root instanceof Folder)) {
				// The library mirrors the folder, so no folder means no books
				$this->books->deleteMissing($uid, []);
				return;
			}

			$existingByFolder = [];
			foreach ($this->books->findByUserId($uid) as $book) {
				$existingByFolder[$book->getFolderPath()][] = $book;
			}

			$seenHashes = [];
			$this->scanFolder($uid, $root, $existingByFolder, $seenHashes);

			// Only prune after a complete walk: an aborted scan must not drop books it never reached
			$removed = $this->books->deleteMissing($uid, $seenHashes);
			if ($removed > 0) {
				$this->logger->info("Removed $removed audiobooks whose files are gone for user '$uid'");
			}
		} catch (\Throwable $e) {
			$this->logger->error('Audiobook scan failed: ' . $e->getMessage(), ['exception' => $e]);
		} finally {
			$this->progress->end($uid, ScanProgress::AUDIOBOOKS);
		}
	}

	/**
	 * @param array<string, list<Book>> $existingByFolder
	 * @param list<string> $seenHashes
	 */
	private function scanFolder(string $uid, Folder $folder, array $existingByFolder, array &$seenHashes): void {
		$this->progress->beat($uid, ScanProgress::AUDIOBOOKS);
		$audio = [];
		foreach ($folder->getDirectoryListing() as $node) {
			if ($node instanceof Folder) {
				$this->scanFolder($uid, $node, $existingByFolder, $seenHashes);
			} elseif ($node instanceof File && in_array(strtolower(pathinfo($node->getName(), PATHINFO_EXTENSION)), self::AUDIO_EXTENSIONS, true)) {
				$audio[] = $node;
			}
		}
		if ($audio === []) {
			return;
		}

		$existing = $existingByFolder[$folder->getPath()] ?? [];
		if ($this->isUnchanged($existing, $audio)) {
			foreach ($existing as $book) {
				$seenHashes[] = $book->getSourceHash();
			}
			return;
		}

		$scanned = [];
		$pictures = [];
		foreach ($audio as $file) {
			$this->progress->beat($uid, ScanProgress::AUDIOBOOKS);
			$info = $this->analyze($file);
			if ($info === null) {
				continue;
			}
			$scanned[] = $this->toScannedFile($file, $info);
			$picture = $info['comments']['picture'][0] ?? null;
			if (is_array($picture) && ($picture['data'] ?? '') !== '') {
				$pictures[$file->getPath()] = $picture['data'];
			}
		}

		foreach ($this->grouper->group($folder->getPath(), $scanned) as $draft) {
			$this->save($uid, $draft, $pictures[$draft->coverPath] ?? null);
			$seenHashes[] = self::sourceHash($draft);
		}
	}

	/**
	 * A folder is unchanged when its books cover exactly its audio files and no
	 * file is newer than what was saved: then nothing needs reading again.
	 *
	 * @param list<Book> $existing
	 * @param list<File> $audio
	 */
	private function isUnchanged(array $existing, array $audio): bool {
		if ($existing === []) {
			return false;
		}
		$known = [];
		$savedMtime = 0;
		foreach ($existing as $book) {
			$savedMtime = max($savedMtime, $book->getMtime());
			foreach ($this->chapters->findByBookId($book->getId()) as $chapter) {
				$known[$chapter->getPath()] = true;
			}
		}
		$current = [];
		$currentMtime = 0;
		foreach ($audio as $file) {
			$current[$file->getPath()] = true;
			$currentMtime = max($currentMtime, $file->getMTime());
		}
		ksort($known);
		ksort($current);
		return array_keys($known) === array_keys($current) && $currentMtime <= $savedMtime;
	}

	/**
	 * @return Id3Info|null
	 */
	private function analyze(File $file): ?array {
		try {
			// Read in place: copying hour-long audiobooks to a temp file for every scan is too slow
			$localPath = $file->getStorage()->getLocalFile($file->getInternalPath());
			if (!is_string($localPath) || !file_exists($localPath)) {
				$this->logger->warning('Could not read audiobook file: ' . $file->getPath());
				return null;
			}
			$getID3 = new getID3();
			$info = $getID3->analyze($localPath);
			getid3_lib::CopyTagsToComments($info);
			/** @var Id3Info $info */
			if (($info['quicktime']['chapters'] ?? []) === [] && in_array(strtolower(pathinfo($file->getName(), PATHINFO_EXTENSION)), ['m4b', 'm4a', 'mp4'], true)) {
				$info['quicktime']['chapters'] = $this->textTrackChapters($file);
			}
			return $info;
		} catch (\Throwable $e) {
			$this->logger->warning('Failed to read audiobook file ' . $file->getPath() . ': ' . $e->getMessage());
			return null;
		}
	}

	/**
	 * @return list<array{timestamp: float, title: string}>
	 */
	private function textTrackChapters(File $file): array {
		$handle = $file->fopen('rb');
		if (!is_resource($handle)) {
			return [];
		}
		try {
			return $this->mp4Chapters->read($handle, (int)$file->getSize());
		} finally {
			fclose($handle);
		}
	}

	/**
	 * @param Id3Info $info
	 */
	private function toScannedFile(File $file, array $info): ScannedAudioFile {
		$tag = function (string $name) use ($info): ?string {
			$value = $info['comments'][$name][0] ?? null;
			return is_scalar($value) ? trim((string)$value) : null;
		};

		$chapters = [];
		foreach ($info['quicktime']['chapters'] ?? [] as $chapter) {
			if (isset($chapter['timestamp'])) {
				$chapters[] = ['timestamp' => (float)$chapter['timestamp'], 'title' => $chapter['title'] ?? ''];
			}
		}

		return new ScannedAudioFile(
			path: $file->getPath(),
			name: $file->getName(),
			mtime: $file->getMTime(),
			title: $tag('title'),
			album: $tag('album'),
			artist: $tag('artist'),
			albumArtist: $tag('album_artist') ?? $tag('band'),
			composer: $tag('composer'),
			playtime: (float)($info['playtime_seconds'] ?? 0),
			chapters: $chapters,
		);
	}

	private function save(string $uid, BookDraft $draft, ?string $cover): void {
		$hash = self::sourceHash($draft);
		$existing = $this->books->findBySourceHash($uid, $hash);
		$book = $existing ?? new Book();

		$book->setUserId($uid);
		$book->setSourceHash($hash);
		$book->setFolderPath($draft->folderPath);
		$book->setTitle($draft->title);
		$book->setAuthorId($this->entityId(JukeboxEntity::TYPE_AUTHOR, $draft->author));
		$book->setNarratorId($this->entityId(JukeboxEntity::TYPE_NARRATOR, $draft->narrator));
		$book->setSeriesId($this->entityId(JukeboxEntity::TYPE_SERIES, $draft->series));
		$book->setSeriesIndex($draft->seriesIndex);
		$book->setDuration($draft->duration);
		$book->setMtime($draft->mtime);
		$book->setCover($cover);
		if ($existing === null) {
			$book->setAdded($this->time->getTime());
		}

		$book = $existing === null ? $this->books->insert($book) : $this->books->update($book);

		$chapters = [];
		foreach ($draft->chapters as $position => $data) {
			$chapter = new BookChapter();
			$chapter->setPosition($position);
			$chapter->setTitle($data['title']);
			$chapter->setPath($data['path']);
			$chapter->setStartMs($data['startMs']);
			$chapter->setDurationMs($data['durationMs']);
			$chapters[] = $chapter;
		}
		$this->chapters->replaceForBook($book->getId(), $chapters);
	}

	/** A book's identity across rescans; a fixed-length key, not a security measure */
	private static function sourceHash(BookDraft $draft): string {
		return hash('xxh128', $draft->sourceKey);
	}

	private function entityId(string $type, ?string $name): ?int {
		return $name === null ? null : $this->entities->findOrCreate($type, $name)->getId();
	}
}
