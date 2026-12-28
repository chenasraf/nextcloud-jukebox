<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Integration\Db;

use OCA\Jukebox\Db\Book;
use OCA\Jukebox\Db\BookChapter;
use OCA\Jukebox\Db\BookChapterMapper;
use OCA\Jukebox\Db\BookMapper;
use OCA\Jukebox\Db\BookProgressMapper;
use OCA\Jukebox\Db\JukeboxEntity;
use OCA\Jukebox\Db\JukeboxEntityMapper;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

class BookMapperTest extends TestCase {
	private const USER = 'jukebox-test-user';
	private const OTHER_USER = 'jukebox-test-other';
	private const COVER = "\xff\xd8\xff\xe0\x00\x10JFIF\x00\xff\xd9";

	private BookMapper $books;
	private BookChapterMapper $chapters;
	private JukeboxEntityMapper $entities;
	private BookProgressMapper $progress;

	protected function setUp(): void {
		parent::setUp();
		$this->books = Server::get(BookMapper::class);
		$this->progress = Server::get(BookProgressMapper::class);
		$this->chapters = Server::get(BookChapterMapper::class);
		$this->entities = Server::get(JukeboxEntityMapper::class);
		$this->cleanUp();
	}

	protected function tearDown(): void {
		$this->cleanUp();
		parent::tearDown();
	}

	public function testFindOrCreateReturnsOneEntityPerNormalizedName(): void {
		$first = $this->entities->findOrCreate(JukeboxEntity::TYPE_AUTHOR, 'Jukebox Test Author');
		$again = $this->entities->findOrCreate(JukeboxEntity::TYPE_AUTHOR, '  jukebox TEST author ');
		$narrator = $this->entities->findOrCreate(JukeboxEntity::TYPE_NARRATOR, 'Jukebox Test Author');

		$this->assertSame($first->getId(), $again->getId());
		$this->assertSame('Jukebox Test Author', $again->getName());
		$this->assertNotSame($first->getId(), $narrator->getId());
	}

	public function testBookRoundTripsWithCoverAndEntities(): void {
		$author = $this->entities->findOrCreate(JukeboxEntity::TYPE_AUTHOR, 'Jukebox Test Writer');
		$series = $this->entities->findOrCreate(JukeboxEntity::TYPE_SERIES, 'Jukebox Test Series');
		$book = $this->books->insert($this->book('A Parade of Horribles', $author->getId(), $series->getId(), '8'));

		$loaded = $this->books->findBySourceHash(self::USER, $book->getSourceHash());

		$this->assertNotNull($loaded);
		$this->assertSame('A Parade of Horribles', $loaded->getTitle());
		$this->assertSame($author->getId(), $loaded->getAuthorId());
		$this->assertSame($series->getId(), $loaded->getSeriesId());
		$this->assertSame('8', $loaded->getSeriesIndex());
		$this->assertSame(self::COVER, $loaded->getCover());
	}

	public function testBooksAreScopedToTheirUser(): void {
		$book = $this->books->insert($this->book('Mine'));

		$this->assertNull($this->books->findBySourceHash(self::OTHER_USER, $book->getSourceHash()));
		$this->assertCount(1, $this->books->findByUserId(self::USER));
		$this->assertCount(0, $this->books->findByUserId(self::OTHER_USER));
	}

	public function testChaptersComeBackInOrderAndAreReplacedTogether(): void {
		$book = $this->books->insert($this->book('The Final Empire'));
		$this->chapters->replaceForBook($book->getId(), [
			$this->chapter(1, 'Part 2 start', 'part2.m4b', 0),
			$this->chapter(0, 'Prologue', 'part1.m4b', 0),
		]);

		$titles = fn () => array_map(fn (BookChapter $c) => $c->getTitle(), $this->chapters->findByBookId($book->getId()));
		$this->assertSame(['Prologue', 'Part 2 start'], $titles());

		$this->chapters->replaceForBook($book->getId(), [$this->chapter(0, 'Only chapter', 'book.m4b', 0)]);
		$this->assertSame(['Only chapter'], $titles());
	}

	public function testDeletingABookRemovesItsChapters(): void {
		$book = $this->books->insert($this->book('Gone'));
		$this->chapters->replaceForBook($book->getId(), [$this->chapter(0, 'One', 'gone.mp3', 0)]);

		$this->books->deleteWithChapters($book);

		$this->assertSame([], $this->books->findByUserId(self::USER));
		$this->assertSame([], $this->chapters->findByBookId($book->getId()));
	}

	public function testProgressIsSavedOncePerBookAndUpdatedInPlace(): void {
		$book = $this->books->insert($this->book('Resumable'));

		$this->progress->save(self::USER, $book->getId(), 0, 30_000, 30_000, 100);
		$this->progress->save(self::USER, $book->getId(), 1, 5_000, 3_605_000, 200);

		$saved = $this->progress->findForBook(self::USER, $book->getId());
		$this->assertNotNull($saved);
		$this->assertSame(1, $saved->getFileIndex());
		$this->assertSame(5_000, $saved->getPositionMs());
		$this->assertSame(3_605_000, $saved->getBookPositionMs());
		$this->assertSame(200, $saved->getUpdated());
		$this->assertNull($this->progress->findForBook(self::OTHER_USER, $book->getId()));
	}

	public function testProgressForManyBooksComesBackByBookId(): void {
		$first = $this->books->insert($this->book('First'));
		$second = $this->books->insert($this->book('Second'));
		$this->progress->save(self::USER, $first->getId(), 0, 1_000, 1_000, 100);

		$found = $this->progress->findForBooks(self::USER, [$first->getId(), $second->getId()]);

		$this->assertSame([$first->getId()], array_keys($found));
		$this->assertSame(1_000, $found[$first->getId()]->getBookPositionMs());
	}

	public function testDeletingABookRemovesItsProgress(): void {
		$book = $this->books->insert($this->book('Gone'));
		$this->progress->save(self::USER, $book->getId(), 0, 1_000, 1_000, 100);

		$this->books->deleteWithChapters($book);

		$this->assertNull($this->progress->findForBook(self::USER, $book->getId()));
	}

	public function testDeleteMissingKeepsSeenBooksOnly(): void {
		$kept = $this->books->insert($this->book('Kept'));
		$gone = $this->books->insert($this->book('Gone'));
		$this->chapters->replaceForBook($gone->getId(), [$this->chapter(0, 'One', 'gone.mp3', 0)]);

		$this->assertSame(1, $this->books->deleteMissing(self::USER, [$kept->getSourceHash()]));
		$this->assertSame(['Kept'], array_map(fn (Book $b) => $b->getTitle(), $this->books->findByUserId(self::USER)));
		$this->assertSame([], $this->chapters->findByBookId($gone->getId()));
	}

	private function book(string $title, ?int $authorId = null, ?int $seriesId = null, ?string $seriesIndex = null): Book {
		$book = new Book();
		$book->setUserId(self::USER);
		$book->setTitle($title);
		$book->setSourceHash(md5(self::USER . '/' . $title));
		$book->setFolderPath('/' . self::USER . '/files/Audiobooks/' . $title);
		$book->setAuthorId($authorId);
		$book->setSeriesId($seriesId);
		$book->setSeriesIndex($seriesIndex);
		$book->setCover(self::COVER);
		$book->setDuration(3600);
		$book->setMtime(1_700_000_000);
		return $book;
	}

	private function chapter(int $position, string $title, string $file, int $startMs): BookChapter {
		$chapter = new BookChapter();
		$chapter->setPosition($position);
		$chapter->setTitle($title);
		$chapter->setPath('/' . self::USER . '/files/Audiobooks/' . $file);
		$chapter->setStartMs($startMs);
		$chapter->setDurationMs(60_000);
		return $chapter;
	}

	private function cleanUp(): void {
		$db = Server::get(IDBConnection::class);
		foreach ($this->books->findByUserId(self::USER) as $book) {
			$this->books->deleteWithChapters($book);
		}
		$qb = $db->getQueryBuilder();
		$qb->delete('jukebox_entities')
			->where($qb->expr()->in('name', $qb->createNamedParameter(['Jukebox Test Author', 'Jukebox Test Writer', 'Jukebox Test Series'], \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR_ARRAY)))
			->executeStatement();
	}
}
