<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use OCP\AppFramework\Db\Entity;

/**
 * A listener's own list of things to play, in their order.
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string getName()
 * @method void setName(string $name)
 * @method string|null getDescription()
 * @method void setDescription(?string $description)
 * @method int getCreated()
 * @method void setCreated(int $created)
 * @method int getUpdated()
 * @method void setUpdated(int $updated)
 * @method string|null getRules()
 * @method void setRules(?string $json)
 * @method int getLastIndex()
 * @method void setLastIndex(int $index)
 */
class Playlist extends Entity {
	protected string $userId = '';
	protected string $name = '';
	protected ?string $description = null;
	protected int $created = 0;
	protected int $updated = 0;
	/** The item the listener last played, to carry on from */
	protected int $lastIndex = 0;
	/** A smart playlist's rules as JSON: it fills itself instead of holding chosen items */
	protected ?string $rules = null;

	public function __construct() {
		$this->addType('userId', 'string');
		$this->addType('name', 'string');
		$this->addType('description', 'string');
		$this->addType('created', 'integer');
		$this->addType('updated', 'integer');
		$this->addType('lastIndex', 'integer');
		$this->addType('rules', 'string');
	}
}
