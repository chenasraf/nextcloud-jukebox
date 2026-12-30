<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Db\Track;
use OCA\Jukebox\Db\TrackMapper;
use OCA\Jukebox\Service\MusicScannerService;
use OCA\Jukebox\Service\ScanProgress;
use OCA\Jukebox\Service\SettingsService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class MusicScannerServiceTest extends TestCase {
	private const FIXTURE = __DIR__ . '/../../fixtures/fixture.mp3';
	private const MTIME = 1_700_000_000;

	private IRootFolder&MockObject $rootFolder;
	private IUserManager&MockObject $userManager;
	private TrackMapper&MockObject $mapper;
	private MusicScannerService $scanner;

	protected function setUp(): void {
		parent::setUp();
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->mapper = $this->createMock(TrackMapper::class);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getString')->willReturnArgument(2);

		$progress = $this->createMock(ScanProgress::class);
		$progress->method('begin')->willReturn(true);

		$this->scanner = new MusicScannerService(
			$this->rootFolder,
			$this->userManager,
			new NullLogger(),
			$settings,
			$this->mapper,
			$progress,
		);
	}

	public function testScanAllUsersScansEverySignedInUser(): void {
		$this->userManager->method('callForSeenUsers')->willReturnCallback(function (\Closure $callback): void {
			foreach (['alice', 'bob'] as $uid) {
				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				$callback($user);
			}
		});
		$scanned = [];
		$this->rootFolder->method('getUserFolder')->willReturnCallback(function (string $uid) use (&$scanned): Folder {
			$scanned[] = $uid;
			return $this->userFolder([]);
		});

		$this->scanner->scanAllUsers();

		$this->assertSame(['alice', 'bob'], $scanned);
	}

	public function testNewFilesAreReadAndSaved(): void {
		$this->rootFolder->method('getUserFolder')->willReturn($this->userFolder([$this->song()]));
		$this->mapper->method('findByUserIdAndPath')->willReturn(null);

		$this->mapper->expects($this->once())->method('insert')->with($this->callback(
			fn (Track $t) => $t->getTitle() === 'Fixture Song'
				&& $t->getArtist() === 'Fixture Artist'
				&& $t->getAlbum() === 'Fixture Album'
				&& $t->getMtime() === self::MTIME,
		));
		$this->mapper->expects($this->never())->method('update');

		$this->scanner->scanUserByUID('alice');
	}

	public function testUnchangedFilesAreSkippedButStillCountAsPresent(): void {
		$song = $this->song();
		// Reading the file would mean the scanner did not skip it
		$song->expects($this->never())->method('fopen');
		$this->rootFolder->method('getUserFolder')->willReturn($this->userFolder([$song]));
		$this->mapper->method('findByUserIdAndPath')->willReturn($this->existingTrack(self::MTIME));

		$this->mapper->expects($this->never())->method('insert');
		$this->mapper->expects($this->never())->method('update');
		$this->mapper->expects($this->once())->method('deleteMissing')
			->with('alice', ['/alice/files/Music/fixture.mp3']);

		$this->scanner->scanUserByUID('alice');
	}

	public function testChangedFilesAreReadAgain(): void {
		$this->rootFolder->method('getUserFolder')->willReturn($this->userFolder([$this->song()]));
		$this->mapper->method('findByUserIdAndPath')->willReturn($this->existingTrack(self::MTIME - 60));

		$this->mapper->expects($this->once())->method('update')->with($this->callback(
			fn (Track $t) => $t->getTitle() === 'Fixture Song' && $t->getMtime() === self::MTIME,
		));

		$this->scanner->scanUserByUID('alice');
	}

	public function testMissingMusicFolderEmptiesTheLibrary(): void {
		$userFolder = $this->createMock(self::userFolderClass());
		$userFolder->method('get')->willThrowException(new NotFoundException());
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		$this->mapper->expects($this->once())->method('deleteMissing')->with('alice', []);

		$this->scanner->scanUserByUID('alice');
	}

	/**
	 * @param list<File> $files
	 */
	private function userFolder(array $files): Folder&MockObject {
		$music = $this->createMock(Folder::class);
		$music->method('getPath')->willReturn('/alice/files/Music');
		$music->method('getDirectoryListing')->willReturn($files);

		$userFolder = $this->createMock(self::userFolderClass());
		$userFolder->method('get')->with('Music')->willReturn($music);
		return $userFolder;
	}

	/**
	 * Newer servers type getUserFolder() as IUserFolder, older ones as Folder.
	 *
	 * @return class-string<Folder>
	 */
	private static function userFolderClass(): string {
		return interface_exists(\OCP\Files\IUserFolder::class) ? \OCP\Files\IUserFolder::class : Folder::class;
	}

	private function song(): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getMimeType')->willReturn('audio/mpeg');
		$file->method('getPath')->willReturn('/alice/files/Music/fixture.mp3');
		$file->method('getName')->willReturn('fixture.mp3');
		$file->method('getMTime')->willReturn(self::MTIME);
		$file->method('fopen')->willReturnCallback(fn () => fopen(self::FIXTURE, 'r'));
		return $file;
	}

	private function existingTrack(int $mtime): Track {
		$track = new Track();
		$track->setId(7);
		$track->setUserId('alice');
		$track->setPath('/alice/files/Music/fixture.mp3');
		$track->setTitle('Stored title');
		$track->setMtime($mtime);
		$track->resetUpdatedFields();
		return $track;
	}
}
