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
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method int getEpisodeId()
 * @method void setEpisodeId(int $episodeGuid)
 * @method string getEpisodeGuid()
 * @method void setEpisodeGuid(string $episodeGuid)
 * @method string getAction()
 * @method void setAction(string $action)
 * @method int getTimestamp()
 * @method void setTimestamp(int $timestamp)
 * @method int|null getPosition()
 * @method void setPosition(?int $position)
 * @method int|null getTotal()
 * @method void setTotal(?int $total)
 * @method string|null getDevice()
 * @method void setDevice(?string $device)
 * @method int|null getGpodderSyncedAt()
 * @method void setGpodderSyncedAt(?int $time)
 */
class PodcastEpisodePlay extends Entity implements JsonSerializable {
	protected string $userId = '';
	protected string $episodeGuid = '';
	protected int $episodeId = 0;
	protected string $action = '';
	protected int $timestamp = 0;
	protected ?int $position = null;
	protected ?int $total = null;
	protected ?string $device = null;
	/** When this event reached gPodder Sync; null while it's unsent */
	protected ?int $gpodderSyncedAt = null;

	public function __construct() {
		$this->addType('id', 'integer');
		$this->addType('userId', 'string');
		$this->addType('episodeGuid', 'string');
		$this->addType('episodeId', 'integer');
		$this->addType('action', 'string');
		$this->addType('timestamp', 'integer');
		$this->addType('position', 'integer');
		$this->addType('total', 'integer');
		$this->addType('device', 'string');
		$this->addType('gpodderSyncedAt', 'integer');
	}

	#[\Override]
	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'userId' => $this->getUserId(),
			'episodeId' => $this->getEpisodeGuid(),
			'episodeGuid' => $this->getEpisodeGuid(),
			'action' => $this->getAction(),
			'timestamp' => $this->getTimestamp(),
			'position' => $this->getPosition(),
			'total' => $this->getTotal(),
			'device' => $this->getDevice(),
		];
	}
}
