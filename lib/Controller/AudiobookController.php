<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\Db\Book;
use OCA\Jukebox\Db\BookBookmark;
use OCA\Jukebox\Db\BookBookmarkMapper;
use OCA\Jukebox\Db\BookChapterMapper;
use OCA\Jukebox\Db\BookListenedMapper;
use OCA\Jukebox\Db\BookMapper;
use OCA\Jukebox\Db\BookProgress;
use OCA\Jukebox\Db\BookProgressMapper;
use OCA\Jukebox\Db\JukeboxEntity;
use OCA\Jukebox\Db\JukeboxEntityMapper;
use OCA\Jukebox\Http\RangedFileResponse;
use OCA\Jukebox\ResponseDefinitions;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\RequestHeader;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\StreamResponse;
use OCP\AppFramework\OCSController;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * @psalm-import-type JukeboxBookSummary from ResponseDefinitions
 * @psalm-import-type JukeboxBookmark from ResponseDefinitions
 */
class AudiobookController extends OCSController {
	/** The furthest a save can move forward and still count as listening, at up to 3× speed */
	private const LISTENED_STEP_MS = 90_000;

	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private BookMapper $books,
		private BookChapterMapper $chapters,
		private JukeboxEntityMapper $entities,
		private IRootFolder $rootFolder,
		private BookProgressMapper $progress,
		private BookBookmarkMapper $bookmarks,
		private BookListenedMapper $listened,
		private ITimeFactory $time,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * List the current user's audiobooks
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{books: list<JukeboxBookSummary>}, array{}>
	 *                                                                                        |JSONResponse<Http::STATUS_UNAUTHORIZED, array{message: string}, array{}>
	 *
	 * 200: The user's audiobooks
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/audiobooks')]
	public function index(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$books = $this->books->findByUserId($user->getUID());
		$people = $this->entitiesFor($books);
		$progress = $this->progress->findForBooks($user->getUID(), array_map(fn (Book $book) => $book->getId(), $books));
		return new JSONResponse(['books' => array_map(
			fn (Book $book) => $this->summary($book, $people, $progress[$book->getId()] ?? null),
			$books,
		)]);
	}

	/**
	 * Get one audiobook with its files and chapters
	 *
	 * @param int $id Book ID
	 * @return JSONResponse<Http::STATUS_OK, array{
	 *   book: JukeboxBookSummary,
	 *   files: list<array{index: int, name: string}>,
	 *   chapters: list<array{position: int, title: string|null, fileIndex: int, startMs: int, durationMs: int}>,
	 *   progress: array{fileIndex: int, positionMs: int, bookPositionMs: int, updated: int}|null,
	 *   listened: list<int>,
	 * }, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: The book; `listened` holds the positions of the chapters listened to
	 * 401: Not signed in
	 * 404: No such book for this user
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/audiobooks/{id}')]
	public function show(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$book = $this->findBook($user->getUID(), $id);
		if ($book === null) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		[$files, $chapters] = $this->layout($book);
		$progress = $this->progress->findForBook($user->getUID(), $book->getId());

		return new JSONResponse([
			'book' => $this->summary($book, $this->entitiesFor([$book]), $progress),
			'files' => array_map(fn (string $path, int $index) => ['index' => $index, 'name' => basename($path)], array_keys($files), array_values($files)),
			'chapters' => $chapters,
			'progress' => $progress === null ? null : [
				'fileIndex' => $progress->getFileIndex(),
				'positionMs' => $progress->getPositionMs(),
				'bookPositionMs' => $progress->getBookPositionMs(),
				'updated' => $progress->getUpdated(),
			],
			'listened' => $this->listened->positions($user->getUID(), $book->getId()),
		]);
	}

	/**
	 * Save where the user is in a book
	 *
	 * @param int $id Book ID
	 * @param int $fileIndex File index, as listed by the book endpoint
	 * @param int $positionMs Position in that file, in milliseconds
	 * @return JSONResponse<Http::STATUS_OK, array{bookPositionMs: int}, array{}>
	 *                                                                            |JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: Saved; returns the position measured from the start of the book
	 * 401: Not signed in
	 * 404: No such book or file
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/audiobooks/{id}/progress')]
	public function saveProgress(int $id, int $fileIndex, int $positionMs): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$book = $this->findBook($user->getUID(), $id);
		if ($book === null) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		[$files, $chapters] = $this->layout($book);
		if ($fileIndex < 0 || $fileIndex >= count($files)) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		$before = 0;
		$fileLength = 0;
		foreach ($chapters as $chapter) {
			if ($chapter['fileIndex'] < $fileIndex) {
				$before += $chapter['durationMs'];
			} elseif ($chapter['fileIndex'] === $fileIndex) {
				$fileLength += $chapter['durationMs'];
			}
		}
		$positionMs = max(0, $fileLength > 0 ? min($positionMs, $fileLength) : $positionMs);

		$previous = $this->progress->findForBook($user->getUID(), $book->getId())?->getBookPositionMs();
		$saved = $this->progress->save($user->getUID(), $book->getId(), $fileIndex, $positionMs, $before + $positionMs, $this->time->getTime());

		// Chapters played to their end count as listened. Saves come every few
		// seconds while playing, so a longer jump forward is a seek, which
		// skips chapters rather than listening to them.
		$now = $saved->getBookPositionMs();
		if ($previous !== null && $now > $previous && $now - $previous <= self::LISTENED_STEP_MS) {
			$passed = [];
			foreach (self::spans($chapters) as $span) {
				if ($span['endMs'] > $previous && $span['endMs'] <= $now) {
					$passed[] = $span['position'];
				}
			}
			if ($passed !== []) {
				$this->listened->mark($user->getUID(), $book->getId(), $passed, $this->time->getTime());
			}
		}
		return new JSONResponse(['bookPositionMs' => $now]);
	}

	/**
	 * Mark a chapter as listened to or not
	 *
	 * Marking one listened also moves your place in the book to its end, when
	 * you were before it, so you carry on from the next chapter.
	 *
	 * @param int $id Book ID
	 * @param int $position The chapter's position, as listed by the book endpoint
	 * @param bool $listened Listened to, or not
	 * @param bool $upToHere Also mark every chapter before it (only with listened)
	 * @return JSONResponse<Http::STATUS_OK, array{
	 *   listened: list<int>,
	 *   progress: array{fileIndex: int, positionMs: int, bookPositionMs: int, updated: int}|null,
	 * }, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: Marked; the book's listened chapters and your place in it
	 * 401: Not signed in
	 * 404: No such book or chapter
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/audiobooks/{id}/chapters/{position}/listened', requirements: ['id' => '\d+', 'position' => '\d+'])]
	public function markListened(int $id, int $position, bool $listened, bool $upToHere = false): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$uid = $user->getUID();
		$book = $this->findBook($uid, $id);
		if ($book === null) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		[, $chapters] = $this->layout($book);
		$chapter = null;
		$span = null;
		foreach ($chapters as $i => $candidate) {
			if ($candidate['position'] === $position) {
				$chapter = $candidate;
				$span = self::spans($chapters)[$i];
			}
		}
		if ($chapter === null || $span === null) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		$now = $this->time->getTime();
		$progress = $this->progress->findForBook($uid, $book->getId());
		if ($listened) {
			$positions = $upToHere
				? array_values(array_filter(array_column($chapters, 'position'), fn (int $p) => $p <= $position))
				: [$position];
			$this->listened->mark($uid, $book->getId(), $positions, $now);
			if ($progress === null || $progress->getBookPositionMs() < $span['endMs']) {
				$progress = $this->progress->save($uid, $book->getId(), $chapter['fileIndex'], $chapter['startMs'] + $chapter['durationMs'], $span['endMs'], $now);
			}
		} else {
			$this->listened->unmark($uid, $book->getId(), $position);
		}

		return new JSONResponse([
			'listened' => $this->listened->positions($uid, $book->getId()),
			'progress' => $progress === null ? null : [
				'fileIndex' => $progress->getFileIndex(),
				'positionMs' => $progress->getPositionMs(),
				'bookPositionMs' => $progress->getBookPositionMs(),
				'updated' => $progress->getUpdated(),
			],
		]);
	}

	/**
	 * Where each chapter starts and ends, measured from the start of the book
	 *
	 * @param list<array{position: int, title: string|null, fileIndex: int, startMs: int, durationMs: int}> $chapters In book order
	 * @return list<array{position: int, startMs: int, endMs: int}> In the same order
	 */
	public static function spans(array $chapters): array {
		$fileStart = [];
		$total = 0;
		foreach ($chapters as $chapter) {
			$fileStart[$chapter['fileIndex']] ??= $total;
			$total += $chapter['durationMs'];
		}
		return array_map(function (array $chapter) use ($fileStart): array {
			$start = $fileStart[$chapter['fileIndex']] + $chapter['startMs'];
			return ['position' => $chapter['position'], 'startMs' => $start, 'endMs' => $start + $chapter['durationMs']];
		}, $chapters);
	}

	/**
	 * List the places marked in a book
	 *
	 * @param int $id Book ID
	 * @return JSONResponse<Http::STATUS_OK, array{bookmarks: list<JukeboxBookmark>}, array{}>
	 *                                                                                         |JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: The book's bookmarks, in book order
	 * 401: Not signed in
	 * 404: No such book for this user
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/audiobooks/{id}/bookmarks')]
	public function listBookmarks(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$book = $this->findBook($user->getUID(), $id);
		if ($book === null) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		return new JSONResponse(['bookmarks' => array_map(
			fn (BookBookmark $b) => $this->bookmarkJson($b),
			$this->bookmarks->findForBook($user->getUID(), $id),
		)]);
	}

	/**
	 * Mark a place in a book, optionally with a note
	 *
	 * @param int $id Book ID
	 * @param int $fileIndex File index, as listed by the book endpoint
	 * @param int $positionMs Position in that file, in milliseconds
	 * @param string|null $note What to remember about this place
	 * @return JSONResponse<Http::STATUS_CREATED, array{bookmark: JukeboxBookmark}, array{}>
	 *                                                                                       |JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 201: Bookmark added
	 * 401: Not signed in
	 * 404: No such book or file
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/audiobooks/{id}/bookmarks')]
	public function addBookmark(int $id, int $fileIndex, int $positionMs, ?string $note = null): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$book = $this->findBook($user->getUID(), $id);
		if ($book === null) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		[$files] = $this->layout($book);
		if ($fileIndex < 0 || $fileIndex >= count($files)) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		$bookmark = new BookBookmark();
		$bookmark->setUserId($user->getUID());
		$bookmark->setBookId($id);
		$bookmark->setFileIndex($fileIndex);
		$bookmark->setPositionMs(max(0, $positionMs));
		$bookmark->setNote(self::cleanNote($note));
		$bookmark->setCreated($this->time->getTime());
		$bookmark = $this->bookmarks->insert($bookmark);
		return new JSONResponse(['bookmark' => $this->bookmarkJson($bookmark)], Http::STATUS_CREATED);
	}

	/**
	 * Change a bookmark's note
	 *
	 * @param int $id Book ID
	 * @param int $bookmarkId Bookmark ID
	 * @param string|null $note The new note; empty removes it
	 * @return JSONResponse<Http::STATUS_OK, array{bookmark: JukeboxBookmark}, array{}>
	 *                                                                                  |JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: Note saved
	 * 401: Not signed in
	 * 404: No such bookmark for this user and book
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/audiobooks/{id}/bookmarks/{bookmarkId}')]
	public function updateBookmark(int $id, int $bookmarkId, ?string $note = null): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$bookmark = $this->bookmarks->findOne($user->getUID(), $id, $bookmarkId);
		if ($bookmark === null) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		$bookmark->setNote(self::cleanNote($note));
		$this->bookmarks->update($bookmark);
		return new JSONResponse(['bookmark' => $this->bookmarkJson($bookmark)]);
	}

	/**
	 * Remove a bookmark
	 *
	 * @param int $id Book ID
	 * @param int $bookmarkId Bookmark ID
	 * @return JSONResponse<Http::STATUS_OK, array{deleted: int}, array{}>
	 *                                                                     |JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: Removed
	 * 401: Not signed in
	 * 404: No such bookmark for this user and book
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/audiobooks/{id}/bookmarks/{bookmarkId}')]
	public function deleteBookmark(int $id, int $bookmarkId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$bookmark = $this->bookmarks->findOne($user->getUID(), $id, $bookmarkId);
		if ($bookmark === null) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		$this->bookmarks->delete($bookmark);
		return new JSONResponse(['deleted' => $bookmarkId]);
	}

	/**
	 * @return JukeboxBookmark
	 */
	private function bookmarkJson(BookBookmark $bookmark): array {
		return [
			'id' => $bookmark->getId(),
			'fileIndex' => $bookmark->getFileIndex(),
			'positionMs' => $bookmark->getPositionMs(),
			'note' => $bookmark->getNote(),
			'created' => $bookmark->getCreated(),
		];
	}

	/** Notes are short free text; an empty one is no note */
	private static function cleanNote(?string $note): ?string {
		$note = trim((string)$note);
		return $note === '' ? null : mb_substr($note, 0, 2000);
	}

	/**
	 * A book's files, numbered in reading order, and its chapters pointing into them.
	 *
	 * @return array{0: array<string, int>, 1: list<array{position: int, title: string|null, fileIndex: int, startMs: int, durationMs: int}>}
	 */
	private function layout(Book $book): array {
		$files = [];
		$chapters = [];
		foreach ($this->chapters->findByBookId($book->getId()) as $chapter) {
			$path = $chapter->getPath();
			if (!isset($files[$path])) {
				$files[$path] = count($files);
			}
			$chapters[] = [
				'position' => $chapter->getPosition(),
				'title' => $chapter->getTitle(),
				'fileIndex' => $files[$path],
				'startMs' => $chapter->getStartMs(),
				'durationMs' => $chapter->getDurationMs(),
			];
		}
		return [$files, $chapters];
	}

	/**
	 * Stream one of a book's files
	 *
	 * @param int $id Book ID
	 * @param int $index File index, as listed by the book endpoint
	 * @return StreamResponse<Http::STATUS_OK|Http::STATUS_PARTIAL_CONTENT|Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE, array{}>
	 *                                                                                                                          |JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: Whole file returned
	 * 206: Requested byte range returned
	 * 401: Not signed in
	 * 404: No such book or file
	 * 416: Requested byte range is outside the file
	 *
	 * @psalm-suppress UndefinedAttributeClass RequestHeader is from Nextcloud 32; older servers ignore it
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequestHeader(name: 'range', description: 'The part of the file to send, to seek or pick up where playback stopped')]
	#[ApiRoute(verb: 'GET', url: '/api/audiobooks/{id}/files/{index}/stream')]
	public function streamFile(int $id, int $index): StreamResponse|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$book = $this->findBook($user->getUID(), $id);
		if ($book === null) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		$paths = [];
		foreach ($this->chapters->findByBookId($book->getId()) as $chapter) {
			$paths[$chapter->getPath()] = true;
		}
		$path = array_keys($paths)[$index] ?? null;
		if ($path === null) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		try {
			$file = $this->rootFolder->get($path);
		} catch (NotFoundException) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		if (!($file instanceof File)) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		// Browsers decide playability from the type, and .m4b is not one they know
		$mimeType = str_ends_with(strtolower($file->getName()), '.m4b') ? 'audio/mp4' : null;
		return new RangedFileResponse($file, $this->request->getHeader('range'), $mimeType);
	}

	/**
	 * Get a book's cover image
	 *
	 * @param int $id Book ID
	 * @return DataDisplayResponse<Http::STATUS_OK, array{Content-Type: string}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_NOT_FOUND, array{message: string}, array{}>
	 *
	 * 200: The cover image
	 * 401: Not signed in
	 * 404: No such book, or it has no cover
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/audiobooks/{id}/cover')]
	public function cover(int $id): DataDisplayResponse|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$book = $this->findBook($user->getUID(), $id);
		$cover = $book?->getCover();
		if ($cover === null || $cover === '') {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		$mime = str_starts_with($cover, "\x89PNG") ? 'image/png' : 'image/jpeg';
		$response = new DataDisplayResponse($cover, Http::STATUS_OK, ['Content-Type' => $mime]);
		$response->cacheFor(3600, false, true);
		return $response;
	}

	private function findBook(string $userId, int $id): ?Book {
		try {
			return $this->books->find($userId, $id);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * @param list<Book> $books
	 * @return array<int, JukeboxEntity>
	 */
	private function entitiesFor(array $books): array {
		$ids = [];
		foreach ($books as $book) {
			foreach ([$book->getAuthorId(), $book->getNarratorId(), $book->getSeriesId()] as $id) {
				if ($id !== null) {
					$ids[] = $id;
				}
			}
		}
		return $this->entities->findByIds($ids);
	}

	/**
	 * @param array<int, JukeboxEntity> $people
	 * @return JukeboxBookSummary
	 */
	private function summary(Book $book, array $people, ?BookProgress $progress = null): array {
		$name = fn (?int $id): ?string => $id === null ? null : ($people[$id] ?? null)?->getName();
		$added = $book->getAdded();
		return [
			'id' => $book->getId(),
			'title' => $book->getTitle(),
			'author' => $name($book->getAuthorId()),
			'narrator' => $name($book->getNarratorId()),
			'series' => $name($book->getSeriesId()),
			'seriesIndex' => $book->getSeriesIndex(),
			'duration' => $book->getDuration(),
			'hasCover' => $book->getCover() !== null && $book->getCover() !== '',
			'progressMs' => $progress?->getBookPositionMs(),
			// When the place in the book was last saved, from any device
			'progressUpdated' => $progress?->getUpdated(),
			'added' => $added > 0 ? $added : null,
			'folderPath' => $book->getFolderPath(),
		];
	}
}
