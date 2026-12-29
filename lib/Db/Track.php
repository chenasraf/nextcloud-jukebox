<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;
use OCP\IURLGenerator;
use OCP\Server;

/**
 * @method int getId()
 * @method void setId(int $id)
 * @method string getPath()
 * @method void setPath(string $path)
 * @method string|null getTitle()
 * @method void setTitle(?string $title)
 * @method int|null getTrackNumber()
 * @method void setTrackNumber(?int $trackNumber)
 * @method int|null getDiscNumber()
 * @method void setDiscNumber(?int $discNumber)
 * @method float|null getReplaygainTrack()
 * @method void setReplaygainTrack(?float $replaygainTrack)
 * @method float|null getReplaygainAlbum()
 * @method void setReplaygainAlbum(?float $replaygainAlbum)
 * @method string|null getLyrics()
 * @method void setLyrics(?string $lyrics)
 * @method string|null getArtist()
 * @method void setArtist(?string $artist)
 * @method string|null getAlbum()
 * @method void setAlbum(?string $album)
 * @method string|null getAlbumArtist()
 * @method void setAlbumArtist(?string $albumArtist)
 * @method int|null getDuration()
 * @method void setDuration(?int $duration)
 * @method string|null getAlbumArt()
 * @method void setAlbumArt(?string $albumArt)
 * @method string|null getGenre()
 * @method void setGenre(?string $genre)
 * @method int|null getYear()
 * @method void setYear(?int $year)
 * @method int|null getBitrate()
 * @method void setBitrate(?int $bitrate)
 * @method string|null getCodec()
 * @method void setCodec(?string $codec)
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method int getMtime()
 * @method void setMtime(int $mtime)
 * @method string|null getRawData()
 * @method void setRawData(?string $rawData)
 * @method bool isFavorited()
 * @method void setFavorited(bool $favorited)
 */
class Track extends Entity implements JsonSerializable {
	protected string $path = '';
	protected ?string $title = null;
	protected ?int $trackNumber = null;
	protected ?int $discNumber = null;
	protected ?float $replaygainTrack = null;
	protected ?float $replaygainAlbum = null;
	/** Embedded lyrics; the API serves them on their own, not with every track */
	protected ?string $lyrics = null;
	protected ?string $artist = null;
	protected ?string $album = null;
	protected ?string $albumArtist = null;
	protected ?int $duration = null;
	protected ?string $albumArt = null;
	protected ?string $genre = null;
	protected ?int $year = null;
	protected ?int $bitrate = null;
	protected ?string $codec = null;
	protected string $userId = '';
	protected int $mtime = 0;
	protected ?string $rawData = null;
	protected bool $favorited = false;

	public function __construct() {
		$this->addType('title', 'string');
		$this->addType('trackNumber', 'integer');
		$this->addType('discNumber', 'integer');
		$this->addType('replaygainTrack', 'float');
		$this->addType('replaygainAlbum', 'float');
		$this->addType('lyrics', 'string');
		$this->addType('artist', 'string');
		$this->addType('album', 'string');
		$this->addType('albumArtist', 'string');
		$this->addType('duration', 'integer');
		$this->addType('albumArt', 'blob');
		$this->addType('genre', 'string');
		$this->addType('year', 'integer');
		$this->addType('bitrate', 'integer');
		$this->addType('codec', 'string');
		$this->addType('rawData', 'string');
		$this->addType('favorited', 'boolean');
	}

	/**
	 * Where the browser loads the track's cover art; null when it has none.
	 * The address names the image, so a changed cover gets a new one and the
	 * old can be cached for good.
	 */
	public function getAlbumArtUrl(): ?string {
		return self::artUrl($this->id, $this->albumArt);
	}

	/**
	 * @param string|resource|null $art The image, or PostgreSQL's stream of it
	 */
	public static function artUrl(?int $trackId, mixed $art): ?string {
		if (is_resource($art)) {
			$art = stream_get_contents($art);
		}
		if ($trackId === null || !is_string($art) || $art === '') {
			return null;
		}
		return Server::get(IURLGenerator::class)->linkToOCSRouteAbsolute('jukebox.music.trackArt', ['id' => $trackId])
			. '?v=' . substr(hash('xxh128', $art), 0, 12);
	}

	/** The cover art's type, from the image's first bytes */
	public static function imageMime(string $image): string {
		return match (true) {
			str_starts_with($image, "\x89PNG") => 'image/png',
			str_starts_with($image, 'GIF') => 'image/gif',
			str_starts_with($image, 'RIFF') && substr($image, 8, 4) === 'WEBP' => 'image/webp',
			default => 'image/jpeg',
		};
	}

	/**
	 * Album order: by disc, then track number, then title. Untagged discs count
	 * as the first and untagged tracks go last, as the album page's query does.
	 */
	public static function compareInAlbum(Track $a, Track $b): int {
		return ($a->getDiscNumber() ?? 1) <=> ($b->getDiscNumber() ?? 1)
			?: ($a->getTrackNumber() ?? PHP_INT_MAX) <=> ($b->getTrackNumber() ?? PHP_INT_MAX)
			?: strnatcasecmp((string)$a->getTitle(), (string)$b->getTitle());
	}

	/**
	 * @return array<string, mixed>
	 */
	#[\Override]
	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'path' => $this->path,
			'title' => $this->title,
			'trackNumber' => $this->trackNumber,
			'discNumber' => $this->discNumber,
			'replayGainTrack' => $this->replaygainTrack,
			'replayGainAlbum' => $this->replaygainAlbum,
			'artist' => $this->artist,
			'album' => $this->album,
			'albumArtist' => $this->albumArtist,
			'duration' => $this->duration,
			'albumArt' => $this->getAlbumArtUrl(),
			'genre' => $this->genre,
			'year' => $this->year,
			'bitrate' => $this->bitrate,
			'codec' => $this->codec,
			'userId' => $this->userId,
			'mtime' => $this->mtime,
			'favorited' => $this->favorited,
		];
	}
}
