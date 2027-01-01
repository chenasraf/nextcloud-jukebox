<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use OCP\AppFramework\Db\Entity;

/**
 * One entry of a playlist: a song, podcast episode, video, YouTube video, radio station or
 * audiobook chapter, named by its type and id (a station by its Radio Browser UUID, a
 * chapter by "bookId:position").
 *
 * @method int getPlaylistId()
 * @method void setPlaylistId(int $playlistId)
 * @method int getPosition()
 * @method void setPosition(int $position)
 * @method string getMediaType()
 * @method void setMediaType(string $type)
 * @method string getMediaId()
 * @method void setMediaId(string $id)
 * @method int getAdded()
 * @method void setAdded(int $added)
 * @method string|null getMediaData()
 * @method void setMediaData(?string $data)
 */
class PlaylistItem extends Entity {
	public const TYPES = ['track', 'podcast', 'video', 'youtube', 'radio', 'chapter'];

	protected int $playlistId = 0;
	protected int $position = 0;
	protected string $mediaType = '';
	protected string $mediaId = '';
	protected int $added = 0;
	/** A station's details as JSON, from when it was added, for when radio-browser stops listing it */
	protected ?string $mediaData = null;

	public function __construct() {
		$this->addType('playlistId', 'integer');
		$this->addType('position', 'integer');
		$this->addType('mediaType', 'string');
		$this->addType('mediaId', 'string');
		$this->addType('added', 'integer');
		$this->addType('mediaData', 'string');
	}
}
