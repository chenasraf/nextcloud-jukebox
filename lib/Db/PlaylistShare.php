<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use OCP\AppFramework\Db\Entity;

/**
 * A playlist shared, read-only, with a user or a group.
 *
 * @method int getPlaylistId()
 * @method void setPlaylistId(int $playlistId)
 * @method string getShareType()
 * @method void setShareType(string $type)
 * @method string getShareWith()
 * @method void setShareWith(string $with)
 * @method int getCreated()
 * @method void setCreated(int $created)
 */
class PlaylistShare extends Entity {
	public const USER = 'user';
	public const GROUP = 'group';

	protected int $playlistId = 0;
	/** USER or GROUP; empty until set, since setting a field to its default doesn't save it */
	protected string $shareType = '';
	/** A user id or a group id */
	protected string $shareWith = '';
	protected int $created = 0;

	public function __construct() {
		$this->addType('playlistId', 'integer');
		$this->addType('created', 'integer');
	}
}
