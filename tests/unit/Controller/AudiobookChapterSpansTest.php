<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Tests\Unit\Controller;

use OCA\Jukebox\Controller\AudiobookController;
use PHPUnit\Framework\TestCase;

final class AudiobookChapterSpansTest extends TestCase {
	public function testSpansCountFromTheStartOfTheBookAcrossFiles(): void {
		$chapter = fn (int $position, int $file, int $start, int $duration) => [
			'position' => $position, 'title' => null, 'fileIndex' => $file, 'startMs' => $start, 'durationMs' => $duration,
		];

		$spans = AudiobookController::spans([
			$chapter(0, 0, 0, 1_000),
			$chapter(1, 0, 1_000, 2_000),
			$chapter(2, 1, 0, 500),
			$chapter(3, 1, 500, 700),
		]);

		$this->assertSame([
			['position' => 0, 'startMs' => 0, 'endMs' => 1_000],
			['position' => 1, 'startMs' => 1_000, 'endMs' => 3_000],
			['position' => 2, 'startMs' => 3_000, 'endMs' => 3_500],
			['position' => 3, 'startMs' => 3_500, 'endMs' => 4_200],
		], $spans);
	}
}
