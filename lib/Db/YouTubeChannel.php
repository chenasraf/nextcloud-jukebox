<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * A YouTube channel a listener follows: its new videos come in from its feed.
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string getChannelId()
 * @method void setChannelId(string $channelId)
 * @method string|null getTitle()
 * @method void setTitle(?string $title)
 * @method string|null getThumbnailUrl()
 * @method void setThumbnailUrl(?string $thumbnailUrl)
 * @method int getAdded()
 * @method void setAdded(int $added)
 * @method int|null getLastChecked()
 * @method void setLastChecked(?int $lastChecked)
 * @method string|null getLastError()
 * @method void setLastError(?string $lastError)
 * @method bool getNotifyNewVideos()
 * @method void setNotifyNewVideos(bool $notify)
 */
class YouTubeChannel extends Entity implements JsonSerializable {
	protected string $userId = '';
	protected string $channelId = '';
	protected ?string $title = null;
	protected ?string $thumbnailUrl = null;
	protected int $added = 0;
	/** When its feed was last read, whether or not that worked */
	protected ?int $lastChecked = null;
	/** Why the last read failed; null after one that worked */
	protected ?string $lastError = null;
	/** Tell the listener when the channel publishes; opt-in */
	protected bool $notifyNewVideos = false;

	public function __construct() {
		$this->addType('added', 'integer');
		$this->addType('lastChecked', 'integer');
		$this->addType('notifyNewVideos', 'boolean');
	}

	/**
	 * @return array{id: int, channelId: string, title: ?string, thumbnail: ?string, url: string, added: int, lastChecked: ?int, lastError: ?string, notifyNewVideos: bool}
	 */
	#[\Override]
	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'channelId' => $this->channelId,
			'title' => $this->title,
			'thumbnail' => $this->thumbnailUrl,
			'url' => 'https://www.youtube.com/channel/' . $this->channelId,
			'added' => $this->added,
			'lastChecked' => $this->lastChecked,
			'lastError' => $this->lastError,
			'notifyNewVideos' => $this->notifyNewVideos,
		];
	}
}
