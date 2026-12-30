<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Integration\Service;

use OCA\Jukebox\Db\Book;
use OCA\Jukebox\Db\BookChapter;
use OCA\Jukebox\Db\BookChapterMapper;
use OCA\Jukebox\Db\BookMapper;
use OCA\Jukebox\Db\JukeboxEntityMapper;
use OCA\Jukebox\Service\Audiobook\AudiobookGrouper;
use OCA\Jukebox\Service\Audiobook\Mp4Chapters;
use OCA\Jukebox\Service\AudiobookScannerService;
use OCA\Jukebox\Service\ScanProgress;
use OCA\Jukebox\Service\SettingsService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Storage\IStorage;
use OCP\IUserManager;
use OCP\Server;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Real database and real tag parsing; the user's files are mocks backed by the
 * fixtures, so this runs without a Nextcloud data directory.
 */
class AudiobookScannerServiceTest extends TestCase {
	private const USER = 'jukebox-test-user';
	private const ROOT = '/jukebox-test-user/files/Audiobooks';
	private const M4B = __DIR__ . '/../../fixtures/fixture.m4b';
	private const MP3 = __DIR__ . '/../../fixtures/fixture.mp3';

	private BookMapper $books;
	private BookChapterMapper $chapters;
	private IRootFolder&MockObject $rootFolder;
	private AudiobookScannerService $scanner;
	private int $reads = 0;
	/** Replaced by library(), so a test can change the files between scans */
	private ?Folder $userFolder = null;

	protected function setUp(): void {
		parent::setUp();
		$this->books = Server::get(BookMapper::class);
		$this->chapters = Server::get(BookChapterMapper::class);
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->rootFolder->method('getUserFolder')->willReturnCallback(fn () => $this->userFolder);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getString')->willReturnArgument(2);

		$progress = $this->createMock(ScanProgress::class);
		$progress->method('begin')->willReturn(true);

		$this->scanner = new AudiobookScannerService(
			$this->rootFolder,
			$this->createMock(IUserManager::class),
			new NullLogger(),
			$settings,
			$this->books,
			$this->chapters,
			Server::get(JukeboxEntityMapper::class),
			new AudiobookGrouper(),
			new Mp4Chapters(),
			Server::get(ITimeFactory::class),
			$progress,
		);
		$this->deleteBooks();
	}

	protected function tearDown(): void {
		$this->deleteBooks();
		parent::tearDown();
	}

	public function testScanCreatesBooksWithChaptersAndPeople(): void {
		$this->library([
			'Fixture Author - Fixture Saga' => ['03 Fixture Book.m4b' => self::M4B],
			'Folder Book' => ['01 First.mp3' => self::MP3, '02 Second.mp3' => self::MP3],
		]);

		$this->scanner->scanUserByUID(self::USER);

		$books = $this->booksByTitle();
		$this->assertSame(['Fixture Album', 'Fixture Book'], array_keys($books));

		$m4b = $books['Fixture Book'];
		$this->assertSame('3', $m4b->getSeriesIndex());
		$this->assertNotNull($m4b->getAuthorId());
		$this->assertNotNull($m4b->getNarratorId());
		$this->assertNotNull($m4b->getSeriesId());
		$this->assertSame(3, $m4b->getDuration());
		$this->assertSame(['Opening', 'The Middle'], $this->chapterTitles($m4b));

		$folder = $books['Fixture Album'];
		$this->assertSame(['Fixture Song', 'Fixture Song'], $this->chapterTitles($folder));
		$this->assertNotNull($folder->getAuthorId());
	}

	public function testUnchangedFoldersAreNotReadAgain(): void {
		$this->library(['Folder Book' => ['01 First.mp3' => self::MP3]]);
		$this->scanner->scanUserByUID(self::USER);
		$readsAfterFirstScan = $this->reads;

		$this->scanner->scanUserByUID(self::USER);

		$this->assertSame(1, $readsAfterFirstScan);
		$this->assertSame($readsAfterFirstScan, $this->reads);
		$this->assertCount(1, $this->books->findByUserId(self::USER));
	}

	public function testBooksWhoseFilesAreGoneAreRemoved(): void {
		$this->library([
			'One' => ['a.mp3' => self::MP3],
			'Two' => ['b.mp3' => self::MP3],
		]);
		$this->scanner->scanUserByUID(self::USER);
		$this->assertCount(2, $this->books->findByUserId(self::USER));

		$this->library(['One' => ['a.mp3' => self::MP3]]);
		$this->scanner->scanUserByUID(self::USER);

		$remaining = $this->books->findByUserId(self::USER);
		$this->assertCount(1, $remaining);
		$this->assertSame(self::ROOT . '/One', $remaining[0]->getFolderPath());
	}

	/**
	 * @param array<string, array<string, string>> $folders Folder name => file name => fixture
	 */
	private function library(array $folders): void {
		$subfolders = [];
		foreach ($folders as $folderName => $files) {
			$path = self::ROOT . '/' . $folderName;
			$nodes = [];
			foreach ($files as $name => $fixture) {
				$nodes[] = $this->file($path . '/' . $name, $fixture);
			}
			$subfolders[] = $this->folder($path, $nodes);
		}
		$root = $this->folder(self::ROOT, $subfolders);

		$userFolder = $this->createMock(interface_exists(\OCP\Files\IUserFolder::class) ? \OCP\Files\IUserFolder::class : Folder::class);
		$userFolder->method('get')->with('Audiobooks')->willReturn($root);
		$this->userFolder = $userFolder;
	}

	/**
	 * @param list<File|Folder> $children
	 */
	private function folder(string $path, array $children): Folder&MockObject {
		$folder = $this->createMock(Folder::class);
		$folder->method('getPath')->willReturn($path);
		$folder->method('getName')->willReturn(basename($path));
		$folder->method('getDirectoryListing')->willReturn($children);
		return $folder;
	}

	private function file(string $path, string $fixture): File&MockObject {
		$storage = $this->createMock(IStorage::class);
		$storage->method('getLocalFile')->willReturnCallback(function () use ($fixture) {
			$this->reads++;
			return $fixture;
		});

		$file = $this->createMock(File::class);
		$file->method('getPath')->willReturn($path);
		$file->method('getName')->willReturn(basename($path));
		$file->method('getMTime')->willReturn(1_700_000_000);
		$file->method('getInternalPath')->willReturn(ltrim($path, '/'));
		$file->method('getStorage')->willReturn($storage);
		return $file;
	}

	/**
	 * @return array<string, Book>
	 */
	private function booksByTitle(): array {
		$books = [];
		foreach ($this->books->findByUserId(self::USER) as $book) {
			$books[$book->getTitle()] = $book;
		}
		ksort($books);
		return $books;
	}

	/**
	 * @return list<string|null>
	 */
	private function chapterTitles(Book $book): array {
		return array_map(fn (BookChapter $c) => $c->getTitle(), $this->chapters->findByBookId($book->getId()));
	}

	private function deleteBooks(): void {
		foreach ($this->books->findByUserId(self::USER) as $book) {
			$this->books->deleteWithChapters($book);
		}
	}
}
