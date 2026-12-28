<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * A named thing media points at: an author, narrator or series. Shared across
 * users; only reachable through a user's own media.
 *
 * @method string getName()
 * @method void setName(string $name)
 * @method string getNormalizedName()
 * @method void setNormalizedName(string $normalizedName)
 * @method string getType()
 * @method void setType(string $type)
 * @method string|null getImageBlob()
 * @method void setImageBlob(?string $imageBlob)
 * @method string|null getExternalId()
 * @method void setExternalId(?string $externalId)
 * @method string|null getDescription()
 * @method void setDescription(?string $description)
 */
class JukeboxEntity extends Entity implements JsonSerializable {
	public const TYPE_AUTHOR = 'author';
	public const TYPE_NARRATOR = 'narrator';
	public const TYPE_SERIES = 'series';

	protected string $name = '';
	protected string $normalizedName = '';
	protected string $type = '';
	protected ?string $imageBlob = null;
	protected ?string $externalId = null;
	protected ?string $description = null;

	public function __construct() {
		$this->addType('name', 'string');
		$this->addType('normalizedName', 'string');
		$this->addType('type', 'string');
		$this->addType('imageBlob', 'blob');
		$this->addType('externalId', 'string');
		$this->addType('description', 'string');
	}

	public static function normalize(string $name): string {
		return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name) ?? $name));
	}

	/**
	 * @return array{id: int, name: string, type: string}
	 */
	#[\Override]
	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'name' => $this->name,
			'type' => $this->type,
		];
	}
}
