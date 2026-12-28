<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Http;

use OCA\Jukebox\Http\RangedFileResponse;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\IOutput;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RangedFileResponseTest extends TestCase {
	private const CONTENT = '0123456789abcdefghij';

	/**
	 * @return array<string, array{?string, array{int, int}|null|false}>
	 */
	public static function ranges(): array {
		return [
			'no header' => [null, null],
			'empty header' => ['', null],
			'closed range' => ['bytes=2-5', [2, 5]],
			'open-ended range' => ['bytes=15-', [15, 19]],
			'whole file as a range' => ['bytes=0-', [0, 19]],
			'end past the file is clamped' => ['bytes=10-999', [10, 19]],
			'suffix range' => ['bytes=-4', [16, 19]],
			'suffix longer than the file' => ['bytes=-100', [0, 19]],
			'zero-length suffix' => ['bytes=-0', false],
			'start past the end' => ['bytes=20-', false],
			'start after end' => ['bytes=8-3', false],
			'multiple ranges serve the whole file' => ['bytes=0-1,5-9', null],
			'other unit serves the whole file' => ['items=0-5', null],
			'missing both ends' => ['bytes=-', null],
		];
	}

	/**
	 * @param array{int, int}|null|false $expected
	 */
	#[DataProvider('ranges')]
	public function testParseRange(?string $header, array|null|false $expected): void {
		$this->assertSame($expected, RangedFileResponse::parseRange($header, strlen(self::CONTENT)));
	}

	public function testWholeFile(): void {
		$response = new RangedFileResponse($this->file(), null);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$headers = $response->getHeaders();
		$this->assertSame('audio/mpeg', $headers['Content-Type']);
		$this->assertSame('20', $headers['Content-Length']);
		$this->assertSame('bytes', $headers['Accept-Ranges']);
		$this->assertArrayNotHasKey('Content-Range', $headers);
		$this->assertSame(self::CONTENT, $this->body($response));
	}

	public function testPartialContent(): void {
		$response = new RangedFileResponse($this->file(), 'bytes=5-9');

		$this->assertSame(Http::STATUS_PARTIAL_CONTENT, $response->getStatus());
		$headers = $response->getHeaders();
		$this->assertSame('bytes 5-9/20', $headers['Content-Range']);
		$this->assertSame('5', $headers['Content-Length']);
		$this->assertSame('56789', $this->body($response));
	}

	public function testSuffixRangeReturnsTheTail(): void {
		$response = new RangedFileResponse($this->file(), 'bytes=-3');

		$this->assertSame('bytes 17-19/20', $response->getHeaders()['Content-Range']);
		$this->assertSame('hij', $this->body($response));
	}

	public function testUnsatisfiableRange(): void {
		$response = new RangedFileResponse($this->file(), 'bytes=50-');

		$this->assertSame(Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE, $response->getStatus());
		$this->assertSame('bytes */20', $response->getHeaders()['Content-Range']);
		$this->assertSame('', $this->body($response));
	}

	public function testMimeTypeOverride(): void {
		$response = new RangedFileResponse($this->file(), null, 'video/webm');

		$this->assertSame('video/webm', $response->getHeaders()['Content-Type']);
	}

	public function testQuotesInFileNameAreEscaped(): void {
		$response = new RangedFileResponse($this->file('say "hi".mp3'), null);

		$this->assertSame('inline; filename="say \"hi\".mp3"', $response->getHeaders()['Content-Disposition']);
	}

	public function testSkipsAheadWhenTheStreamCannotSeek(): void {
		$file = $this->createMock(File::class);
		$file->method('getSize')->willReturn(strlen(self::CONTENT));
		$file->method('getMimeType')->willReturn('audio/mpeg');
		$file->method('getName')->willReturn('track.mp3');
		$file->method('getMTime')->willReturn(0);
		// Pipes are not seekable, like some remote storage streams
		$file->method('fopen')->willReturnCallback(function () {
			$handle = popen('printf ' . escapeshellarg(self::CONTENT), 'r');
			$this->assertNotFalse($handle);
			return $handle;
		});

		$response = new RangedFileResponse($file, 'bytes=12-14');

		$this->assertSame('cde', $this->body($response));
	}

	private function file(string $name = 'track.mp3'): File {
		$file = $this->createMock(File::class);
		$file->method('getSize')->willReturn(strlen(self::CONTENT));
		$file->method('getMimeType')->willReturn('audio/mpeg');
		$file->method('getName')->willReturn($name);
		$file->method('getMTime')->willReturn(1_700_000_000);
		$file->method('fopen')->willReturnCallback(function () {
			$handle = fopen('php://memory', 'r+');
			$this->assertNotFalse($handle);
			fwrite($handle, self::CONTENT);
			rewind($handle);
			return $handle;
		});
		return $file;
	}

	private function body(RangedFileResponse $response): string {
		$body = '';
		$output = $this->createMock(IOutput::class);
		$output->method('getHttpResponseCode')->willReturn($response->getStatus());
		$output->method('setOutput')->willReturnCallback(function (string $data) use (&$body): void {
			$body .= $data;
		});
		$response->callback($output);
		return $body;
	}
}
