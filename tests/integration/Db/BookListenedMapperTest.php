<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Integration\Db;

use OCA\Jukebox\Db\BookListenedMapper;
use OCP\Server;
use PHPUnit\Framework\TestCase;

class BookListenedMapperTest extends TestCase {
	private const USER = 'jukebox-test-user';
	private const OTHER_USER = 'jukebox-test-other';
	/** Far from any real book's id */
	private const BOOK = 987_654_321;

	private BookListenedMapper $listened;

	protected function setUp(): void {
		parent::setUp();
		$this->listened = Server::get(BookListenedMapper::class);
		$this->listened->deleteByBookId(self::BOOK);
	}

	protected function tearDown(): void {
		$this->listened->deleteByBookId(self::BOOK);
		parent::tearDown();
	}

	public function testMarksEachChapterOnceIncludingTheFirst(): void {
		$this->listened->mark(self::USER, self::BOOK, [2, 0, 1], 1000);
		$this->listened->mark(self::USER, self::BOOK, [1, 2, 3], 2000);

		$this->assertSame([0, 1, 2, 3], $this->listened->positions(self::USER, self::BOOK));
	}

	public function testUnmarksOneChapterForOneUser(): void {
		$this->listened->mark(self::USER, self::BOOK, [0, 1], 1000);
		$this->listened->mark(self::OTHER_USER, self::BOOK, [1], 1000);

		$this->listened->unmark(self::USER, self::BOOK, 1);

		$this->assertSame([0], $this->listened->positions(self::USER, self::BOOK));
		$this->assertSame([1], $this->listened->positions(self::OTHER_USER, self::BOOK));
	}
}
