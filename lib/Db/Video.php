<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * @method int getId()
 * @method void setId(int $id)
 * @method string getPath()
 * @method void setPath(string $path)
 * @method string|null getTitle()
 * @method void setTitle(?string $title)
 * @method int|null getDuration()
 * @method void setDuration(?int $duration)
 * @method string|null getThumbnail()
 * @method void setThumbnail(?string $thumbnail)
 * @method string|null getGenre()
 * @method void setGenre(?string $genre)
 * @method int|null getYear()
 * @method void setYear(?int $year)
 * @method int|null getBitrate()
 * @method void setBitrate(?int $bitrate)
 * @method int|null getPosition()
 * @method void setPosition(?int $seconds)
 * @method int|null getWatchedAt()
 * @method void setWatchedAt(?int $timestamp)
 * @method string|null getSeries()
 * @method void setSeries(?string $series)
 * @method int|null getSeasonNumber()
 * @method void setSeasonNumber(?int $season)
 * @method int|null getEpisodeNumber()
 * @method void setEpisodeNumber(?int $episode)
 * @method string|null getEpisodeTitle()
 * @method void setEpisodeTitle(?string $title)
 * @method int|null getWidth()
 * @method void setWidth(?int $width)
 * @method int|null getHeight()
 * @method void setHeight(?int $height)
 * @method string|null getVideoCodec()
 * @method void setVideoCodec(?string $videoCodec)
 * @method string|null getAudioCodec()
 * @method void setAudioCodec(?string $audioCodec)
 * @method float|null getFramerate()
 * @method void setFramerate(?float $framerate)
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method int getMtime()
 * @method void setMtime(int $mtime)
 * @method string|null getRawData()
 * @method void setRawData(?string $rawData)
 * @method bool isFavorited()
 * @method void setFavorited(bool $favorited)
 */
class Video extends Entity implements JsonSerializable {
	protected string $path = '';
	protected ?string $title = null;
	protected ?int $duration = null;
	protected ?string $thumbnail = null;
	protected ?string $genre = null;
	protected ?int $year = null;
	protected ?int $bitrate = null;
	protected ?int $width = null;
	protected ?int $height = null;
	protected ?string $videoCodec = null;
	protected ?string $audioCodec = null;
	protected ?float $framerate = null;
	protected string $userId = '';
	protected int $mtime = 0;
	protected ?string $rawData = null;
	protected bool $favorited = false;
	/** The show, season and episode, when the file's name or folders say */
	protected ?string $series = null;
	protected ?int $seasonNumber = null;
	protected ?int $episodeNumber = null;
	protected ?string $episodeTitle = null;
	/** Where the viewer stopped, in seconds, and when; null once watched to the end */
	protected ?int $position = null;
	protected ?int $watchedAt = null;

	public function __construct() {
		$this->addType('title', 'string');
		$this->addType('duration', 'integer');
		$this->addType('thumbnail', 'blob');
		$this->addType('genre', 'string');
		$this->addType('year', 'integer');
		$this->addType('bitrate', 'integer');
		$this->addType('width', 'integer');
		$this->addType('height', 'integer');
		$this->addType('videoCodec', 'string');
		$this->addType('audioCodec', 'string');
		$this->addType('framerate', 'float');
		$this->addType('rawData', 'string');
		$this->addType('favorited', 'boolean');
		$this->addType('series', 'string');
		$this->addType('seasonNumber', 'integer');
		$this->addType('episodeNumber', 'integer');
		$this->addType('episodeTitle', 'string');
		$this->addType('position', 'integer');
		$this->addType('watchedAt', 'integer');
	}

	#[\Override]
	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'path' => $this->path,
			'title' => $this->title,
			'duration' => $this->duration,
			'genre' => $this->genre,
			'year' => $this->year,
			'bitrate' => $this->bitrate,
			'width' => $this->width,
			'height' => $this->height,
			'videoCodec' => $this->videoCodec,
			'audioCodec' => $this->audioCodec,
			'framerate' => $this->framerate,
			'userId' => $this->userId,
			'mtime' => $this->mtime,
			'favorited' => $this->favorited,
			'series' => $this->series,
			'season' => $this->seasonNumber,
			'episode' => $this->episodeNumber,
			'episodeTitle' => $this->episodeTitle,
			'position' => $this->position,
			'watchedAt' => $this->watchedAt,
		];
	}
}
