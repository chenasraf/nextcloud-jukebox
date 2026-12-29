<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service\Audiobook;

use OCA\Jukebox\Service\Audiobook\AudiobookGrouper;
use OCA\Jukebox\Service\Audiobook\BookDraft;
use OCA\Jukebox\Service\Audiobook\ScannedAudioFile;
use PHPUnit\Framework\TestCase;

class AudiobookGrouperTest extends TestCase {
	private const ROOT = '/admin/files/Audiobooks';

	private AudiobookGrouper $grouper;

	protected function setUp(): void {
		parent::setUp();
		$this->grouper = new AudiobookGrouper();
	}

	public function testSingleM4bWithEmbeddedChapters(): void {
		$folder = self::ROOT . '/Matt Dinniman - Dungeon Crawler Carl';
		$books = $this->grouper->group($folder, [
			$this->file($folder, '08 A Parade of Horribles.m4b', [
				'title' => 'A Parade of Horribles - Dungeon Crawler Carl, Book 8',
				'album' => 'A Parade of Horribles',
				'artist' => 'Matt Dinniman',
				'composer' => 'Jeff Hays',
				'playtime' => 600.0,
				'chapters' => [
					['timestamp' => 0.0, 'title' => 'Opening Credits'],
					['timestamp' => 23.242, 'title' => 'Epigraph'],
					['timestamp' => 300.0, 'title' => 'Chapter One'],
				],
			]),
		]);

		$this->assertCount(1, $books);
		$book = $books[0];
		$this->assertSame('A Parade of Horribles', $book->title);
		$this->assertSame('Matt Dinniman', $book->author);
		$this->assertSame('Jeff Hays', $book->narrator);
		$this->assertSame('Dungeon Crawler Carl', $book->series);
		$this->assertSame('8', $book->seriesIndex);
		$this->assertSame(600, $book->duration);
		$this->assertSame(['Opening Credits', 'Epigraph', 'Chapter One'], array_column($book->chapters, 'title'));
		$this->assertSame([0, 23242, 300000], array_column($book->chapters, 'startMs'));
		$this->assertSame([23242, 276758, 300000], array_column($book->chapters, 'durationMs'));
	}

	public function testPartsMergeIntoOneBookByTitleEvenWhenFileNamesDiffer(): void {
		$folder = self::ROOT . '/Mistborn - The Final Empire - Graphic Audio';
		$books = $this->grouper->group($folder, [
			$this->file($folder, 'Brandon Sanderson – Mistborn - The Final Empire - Part 2.m4b', [
				'title' => 'Mistborn - The Final Empire - Part 2',
				'artist' => 'Brandon Sanderson',
				'playtime' => 200.0,
				'chapters' => [['timestamp' => 0.0, 'title' => 'P2 A'], ['timestamp' => 100.0, 'title' => 'P2 B']],
			]),
			$this->file($folder, 'Mistborn - The Final Empire - Part 1.m4b', [
				'title' => 'Mistborn - The Final Empire - Part 1',
				'artist' => 'Brandon Sanderson',
				'playtime' => 100.0,
				'chapters' => [],
			]),
		]);

		$this->assertCount(1, $books);
		$book = $books[0];
		$this->assertSame('Mistborn - The Final Empire', $book->title);
		$this->assertSame(300, $book->duration);
		// Part 1 has no embedded chapters, so it becomes one chapter of its own
		$this->assertSame(['Part 1', 'P2 A', 'P2 B'], array_column($book->chapters, 'title'));
		$this->assertStringEndsWith('Part 1.m4b', $book->chapters[0]['path']);
		$this->assertStringEndsWith('Part 2.m4b', $book->chapters[2]['path']);
		$this->assertSame(100000, $book->chapters[2]['startMs']);
	}

	public function testFileNamedMarkersBecomeNumberedSections(): void {
		$folder = self::ROOT . '/Mistborn - The Final Empire - Graphic Audio';
		$books = $this->grouper->group($folder, [
			$this->file($folder, 'Mistborn - The Final Empire - Part 1.m4b', [
				'title' => 'Mistborn - The Final Empire - Part 1',
				'playtime' => 100.0,
				'chapters' => [['timestamp' => 0.0, 'title' => 'Prologue'], ['timestamp' => 50.0, 'title' => 'Chapter 1']],
			]),
			$this->file($folder, 'Mistborn - The Final Empire - Part 2.m4b', [
				'title' => 'Mistborn - The Final Empire - Part 2',
				'playtime' => 100.0,
				'chapters' => [['timestamp' => 0.0, 'title' => 'MISTBORN0102P01'], ['timestamp' => 50.0, 'title' => 'MISTBORN0102P02']],
			]),
		]);

		$this->assertSame(
			['Prologue', 'Chapter 1', 'Part 2 · 1 of 2', 'Part 2 · 2 of 2'],
			array_column($books[0]->chapters, 'title'),
		);
	}

	public function testFileNamedMarkersInASingleFileBecomeSections(): void {
		$folder = self::ROOT . '/Single';
		$books = $this->grouper->group($folder, [
			$this->file($folder, 'Book.m4b', [
				'title' => 'Book',
				'chapters' => [['timestamp' => 0.0, 'title' => 'track_01'], ['timestamp' => 30.0, 'title' => 'track_02']],
			]),
		]);

		$this->assertSame(['Section 1 of 2', 'Section 2 of 2'], array_column($books[0]->chapters, 'title'));
	}

	public function testSeveralBooksInOneSeriesFolder(): void {
		$folder = self::ROOT . '/Sarah J. Maas - A Court of Thorns and Roses';
		$books = $this->grouper->group($folder, [
			$this->file($folder, '01 A Court of Thorns and Roses - Part 1.m4b', ['artist' => 'Sarah J. Maas']),
			$this->file($folder, '02 A Court of Thorns and Roses - Part 2.m4b', ['artist' => 'Sarah J. Maas']),
			$this->file($folder, '08 A Court of Frost and Starlight.m4b', ['artist' => 'Sarah J. Maas']),
		]);

		$titles = array_map(fn (BookDraft $b) => $b->title, $books);
		sort($titles);
		$this->assertSame(['A Court of Frost and Starlight', 'A Court of Thorns and Roses'], $titles);
		foreach ($books as $book) {
			$this->assertSame('A Court of Thorns and Roses', $book->series);
			$this->assertSame('Sarah J. Maas', $book->author);
		}
		$frost = $books[array_search('A Court of Frost and Starlight', array_map(fn (BookDraft $b) => $b->title, $books), true)];
		$this->assertSame('8', $frost->seriesIndex);
	}

	public function testBooksTitledByTheirFirstChapterStaySeparate(): void {
		$folder = self::ROOT . '/J. K. Rowling - Harry Potter - Full-Cast Audio Editions';
		$tags = fn (string $album) => ['title' => 'Opening Credits', 'album' => $album, 'artist' => 'J.K. Rowling'];
		$books = $this->grouper->group($folder, [
			$this->file($folder, '2 Harry Potter and the Chamber of Secrets.m4b', $tags('Harry Potter and the Chamber of Secrets (Full-Cast Edition)')),
			$this->file($folder, '1 Harry Potter and the Philosopher’s Stone.m4b', $tags('Harry Potter and the Philosopher’s Stone (Full-Cast Edition) (Unabridged)')),
		]);

		$this->assertCount(2, $books);
		usort($books, fn (BookDraft $a, BookDraft $b) => strcmp((string)$a->seriesIndex, (string)$b->seriesIndex));
		$this->assertSame('Harry Potter and the Philosopher’s Stone (Full-Cast Edition) (Unabridged)', $books[0]->title);
		$this->assertSame('Harry Potter and the Chamber of Secrets (Full-Cast Edition)', $books[1]->title);
		foreach ($books as $i => $book) {
			$this->assertSame('Harry Potter - Full-Cast Audio Editions', $book->series);
			$this->assertSame((string)($i + 1), $book->seriesIndex);
			$this->assertCount(1, $book->chapters);
		}
		$this->assertNotSame($books[0]->sourceKey, $books[1]->sourceKey);
	}

	public function testFolderOfMp3sIsOneBookWithAChapterPerFile(): void {
		$folder = self::ROOT . '/Shadows of Self (Mistborn, #5)';
		$books = $this->grouper->group($folder, [
			$this->file($folder, 'MISTBORN05P02.mp3', ['title' => 'MISTBORN05P02', 'album' => 'Mistborn 5: Shadows of Self', 'artist' => 'GraphicAudio', 'playtime' => 50.0]),
			$this->file($folder, 'MISTBORN05P10.mp3', ['title' => 'MISTBORN05P10', 'album' => 'Mistborn 5: Shadows of Self', 'artist' => 'GraphicAudio', 'playtime' => 70.0]),
			$this->file($folder, 'MISTBORN05P01.mp3', ['title' => 'MISTBORN05P01', 'album' => 'Mistborn 5: Shadows of Self', 'artist' => 'GraphicAudio', 'playtime' => 30.0]),
		]);

		$this->assertCount(1, $books);
		$book = $books[0];
		$this->assertSame('Shadows of Self', $book->title);
		$this->assertSame('Mistborn', $book->series);
		$this->assertSame('5', $book->seriesIndex);
		$this->assertSame(150, $book->duration);
		// Natural file order: P01, P02, P10
		$this->assertSame(['MISTBORN05P01', 'MISTBORN05P02', 'MISTBORN05P10'], array_column($book->chapters, 'title'));
		$this->assertSame([0, 0, 0], array_column($book->chapters, 'startMs'));
	}

	public function testUntaggedFilesFallBackToNames(): void {
		$folder = self::ROOT . '/J. R. R. Tolkien - The Hobbit';
		$books = $this->grouper->group($folder, [
			$this->file($folder, '01-Intro.mp3', ['playtime' => 10.0]),
			$this->file($folder, '02-Chapter I. An Unexpected Party.mp3', ['playtime' => 20.0]),
		]);

		$this->assertCount(1, $books);
		$this->assertSame('J. R. R. Tolkien - The Hobbit', $books[0]->title);
		$this->assertSame(['01-Intro', '02-Chapter I. An Unexpected Party'], array_column($books[0]->chapters, 'title'));
	}

	public function testSourceKeysAreStableAndDistinct(): void {
		$folder = self::ROOT . '/Series';
		$files = [
			$this->file($folder, '01 One.m4b', []),
			$this->file($folder, '02 Two.m4b', []),
		];
		$keys = array_map(fn (BookDraft $b) => $b->sourceKey, $this->grouper->group($folder, $files));
		$again = array_map(fn (BookDraft $b) => $b->sourceKey, $this->grouper->group($folder, array_reverse($files)));

		sort($keys);
		sort($again);
		$this->assertCount(2, array_unique($keys));
		$this->assertSame($keys, $again);
	}

	/**
	 * @param array{title?: string, album?: string, artist?: string, albumArtist?: string, composer?: string, playtime?: float, chapters?: list<array{timestamp: float, title: string}>} $tags
	 */
	private function file(string $folder, string $name, array $tags): ScannedAudioFile {
		return new ScannedAudioFile(
			path: $folder . '/' . $name,
			name: $name,
			mtime: 1_700_000_000,
			title: $tags['title'] ?? null,
			album: $tags['album'] ?? null,
			artist: $tags['artist'] ?? null,
			albumArtist: $tags['albumArtist'] ?? null,
			composer: $tags['composer'] ?? null,
			playtime: $tags['playtime'] ?? 60.0,
			chapters: $tags['chapters'] ?? [],
		);
	}
}
