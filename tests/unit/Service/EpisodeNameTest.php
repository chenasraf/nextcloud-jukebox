<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\EpisodeName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EpisodeNameTest extends TestCase {
	/** @return array<string, array{string, ?array{series: string, season: int, episode: int, title: ?string}}> */
	public static function paths(): array {
		return [
			'tagged name' => ['/alice/files/Videos/Severance S01E02 - Half Loop.mkv', ['series' => 'Severance', 'season' => 1, 'episode' => 2, 'title' => 'Half Loop']],
			'dotted release name' => ['/alice/files/TV/The.Expanse.S03E05.Triple.Point.1080p.WEB-DL.x264-GROUP.mkv', ['series' => 'The Expanse', 'season' => 3, 'episode' => 5, 'title' => 'Triple Point']],
			'lower case, no title' => ['/alice/files/Videos/show_name_s2e10.mp4', ['series' => 'show name', 'season' => 2, 'episode' => 10, 'title' => null]],
			'1x02' => ['/alice/files/Videos/Firefly 1x02 The Train Job.avi', ['series' => 'Firefly', 'season' => 1, 'episode' => 2, 'title' => 'The Train Job']],
			'only the code, show from folder' => ['/alice/files/Videos/Dark (2017)/Season 2/S02E01.mkv', ['series' => 'Dark', 'season' => 2, 'episode' => 1, 'title' => null]],
			'season folder and numbered file' => ['/alice/files/Videos/Bluey/Season 1/03 - Keepy Uppy.mp4', ['series' => 'Bluey', 'season' => 1, 'episode' => 3, 'title' => 'Keepy Uppy']],
			'episode word in a season folder' => ['/alice/files/Videos/Bluey/S02/Episode 7.mp4', ['series' => 'Bluey', 'season' => 2, 'episode' => 7, 'title' => null]],
			'a film' => ['/alice/files/Videos/Blade Runner 2049 (2017).mkv', null],
			'numbers that are not episodes' => ['/alice/files/Videos/Holiday/2024 Beach.mp4', null],
			'a season folder with no show above it' => ['/alice/files/Videos/Season 1/01.mp4', null],
		];
	}

	#[DataProvider('paths')]
	public function testParse(string $path, ?array $expected): void {
		$this->assertSame($expected, EpisodeName::parse($path));
	}
}
