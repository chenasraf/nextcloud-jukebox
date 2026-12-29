<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use OCP\AppFramework\Db\Entity;

/**
 * An audiobook in a user's files: one .m4b, several "Part N" .m4b files, or a
 * folder of audio files.
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string getTitle()
 * @method void setTitle(string $title)
 * @method string getSourceHash()
 * @method void setSourceHash(string $sourceHash)
 * @method string getFolderPath()
 * @method void setFolderPath(string $folderPath)
 * @method int|null getAuthorId()
 * @method void setAuthorId(?int $authorId)
 * @method int|null getNarratorId()
 * @method void setNarratorId(?int $narratorId)
 * @method int|null getSeriesId()
 * @method void setSeriesId(?int $seriesId)
 * @method string|null getSeriesIndex()
 * @method void setSeriesIndex(?string $seriesIndex)
 * @method string|null getDescription()
 * @method void setDescription(?string $description)
 * @method string|null getCover()
 * @method void setCover(?string $cover)
 * @method int getDuration()
 * @method void setDuration(int $duration)
 * @method int getMtime()
 * @method void setMtime(int $mtime)
 * @method int getAdded()
 * @method void setAdded(int $added)
 */
class Book extends Entity {
	protected string $userId = '';
	protected string $title = '';
	protected string $sourceHash = '';
	protected string $folderPath = '';
	protected ?int $authorId = null;
	protected ?int $narratorId = null;
	protected ?int $seriesId = null;
	protected ?string $seriesIndex = null;
	protected ?string $description = null;
	protected ?string $cover = null;
	protected int $duration = 0;
	protected int $mtime = 0;
	/** When the book first appeared in the library (Unix seconds) */
	protected int $added = 0;

	public function __construct() {
		$this->addType('userId', 'string');
		$this->addType('title', 'string');
		$this->addType('sourceHash', 'string');
		$this->addType('folderPath', 'string');
		$this->addType('authorId', 'integer');
		$this->addType('narratorId', 'integer');
		$this->addType('seriesId', 'integer');
		$this->addType('seriesIndex', 'string');
		$this->addType('description', 'string');
		$this->addType('cover', 'blob');
		$this->addType('duration', 'integer');
		$this->addType('mtime', 'integer');
		$this->addType('added', 'integer');
	}

	public function getCoverDataUri(): ?string {
		if ($this->cover === null || $this->cover === '') {
			return null;
		}
		$mime = str_starts_with($this->cover, "\x89PNG") ? 'image/png' : 'image/jpeg';
		return 'data:' . $mime . ';base64,' . base64_encode($this->cover);
	}
}
