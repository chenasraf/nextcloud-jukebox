<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Http;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\IOutput;
use OCP\AppFramework\Http\StreamResponse;
use OCP\Files\File;

/**
 * Serves a file with HTTP Range support, so media players can seek.
 *
 * Only single ranges are honoured; a multi-range request gets the whole file,
 * which RFC 9110 allows and every browser media element accepts.
 *
 * Extends StreamResponse so controllers can declare a server type the OpenAPI
 * extractor understands; the streaming itself is done in callback().
 *
 * @template-extends StreamResponse<Http::STATUS_OK|Http::STATUS_PARTIAL_CONTENT|Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE, array<string, mixed>>
 */
class RangedFileResponse extends StreamResponse {
	private const CHUNK_SIZE = 1024 * 1024;

	private int $start = 0;
	private int $length = 0;

	public function __construct(
		private File $file,
		?string $rangeHeader,
		?string $mimeType = null,
	) {
		$size = (int)$file->getSize();
		$range = self::parseRange($rangeHeader, $size);

		if ($range === false) {
			parent::__construct('', Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE);
			$this->addHeader('Content-Range', "bytes */$size");
			$this->addHeader('Accept-Ranges', 'bytes');
			return;
		}

		if ($range === null) {
			parent::__construct('', Http::STATUS_OK);
			$this->length = $size;
		} else {
			parent::__construct('', Http::STATUS_PARTIAL_CONTENT);
			[$this->start, $end] = $range;
			$this->length = $end - $this->start + 1;
			$this->addHeader('Content-Range', "bytes {$this->start}-$end/$size");
		}

		$this->addHeader('Content-Type', $mimeType ?? $file->getMimeType());
		$this->addHeader('Content-Length', (string)$this->length);
		$this->addHeader('Accept-Ranges', 'bytes');
		$this->addHeader('Content-Disposition', 'inline; filename="' . addcslashes($file->getName(), '"\\') . '"');
		$this->setLastModified((new \DateTime())->setTimestamp($file->getMTime()));
	}

	/**
	 * Parse a `Range` header against a file size.
	 *
	 * @return array{0: int, 1: int}|null|false Inclusive [start, end]; null to serve the
	 *                                          whole file; false when unsatisfiable
	 */
	public static function parseRange(?string $header, int $size): array|null|false {
		if ($header === null || $header === '') {
			return null;
		}
		if (!preg_match('/^bytes=(\d*)-(\d*)$/', trim($header), $m) || ($m[1] === '' && $m[2] === '')) {
			return null;
		}

		if ($m[1] === '') {
			// Suffix range: the last N bytes
			$suffix = (int)$m[2];
			if ($suffix === 0 || $size === 0) {
				return false;
			}
			return [max(0, $size - $suffix), $size - 1];
		}

		$start = (int)$m[1];
		$end = $m[2] === '' ? $size - 1 : min((int)$m[2], $size - 1);
		if ($start >= $size || $start > $end) {
			return false;
		}
		return [$start, $end];
	}

	public function callback(IOutput $output): void {
		if ($this->getStatus() === Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE
			|| $output->getHttpResponseCode() === Http::STATUS_NOT_MODIFIED) {
			return;
		}

		$handle = $this->file->fopen('r');
		if ($handle === false) {
			$output->setHttpResponseCode(Http::STATUS_INTERNAL_SERVER_ERROR);
			return;
		}

		$seekable = (bool)(stream_get_meta_data($handle)['seekable'] ?? false);
		if ($this->start > 0 && !($seekable && fseek($handle, $this->start) === 0)) {
			// Some storage backends hand out non-seekable streams: skip ahead by reading
			$toSkip = $this->start;
			while ($toSkip > 0 && !feof($handle)) {
				$skipped = fread($handle, min(self::CHUNK_SIZE, $toSkip));
				if ($skipped === false) {
					break;
				}
				$toSkip -= strlen($skipped);
			}
		}

		$remaining = $this->length;
		while ($remaining > 0 && !feof($handle)) {
			$data = fread($handle, min(self::CHUNK_SIZE, $remaining));
			if ($data === false || $data === '') {
				break;
			}
			$output->setOutput($data);
			$remaining -= strlen($data);
		}

		fclose($handle);
	}
}
