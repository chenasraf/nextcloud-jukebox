<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * A YouTube video a listener added. It plays in YouTube's embedded player, so
 * only what the list shows is kept here.
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string getVideoId()
 * @method void setVideoId(string $videoId)
 * @method string|null getTitle()
 * @method void setTitle(?string $title)
 * @method string|null getChannelName()
 * @method void setChannelName(?string $channelName)
 * @method string|null getChannelUrl()
 * @method void setChannelUrl(?string $channelUrl)
 * @method string|null getThumbnailUrl()
 * @method void setThumbnailUrl(?string $thumbnailUrl)
 * @method int|null getDuration()
 * @method void setDuration(?int $duration)
 * @method int getAdded()
 * @method void setAdded(int $added)
 * @method int|null getPosition()
 * @method void setPosition(?int $position)
 * @method int|null getWatchedAt()
 * @method void setWatchedAt(?int $watchedAt)
 * @method int|null getChannelSubId()
 * @method void setChannelSubId(?int $channelSubId)
 * @method int|null getPublished()
 * @method void setPublished(?int $published)
 */
class YouTubeVideo extends Entity implements JsonSerializable {
	protected string $userId = '';
	protected string $videoId = '';
	protected ?string $title = null;
	protected ?string $channelName = null;
	protected ?string $channelUrl = null;
	protected ?string $thumbnailUrl = null;
	/** Seconds; YouTube's oEmbed doesn't say, so it's known once the video has played */
	protected ?int $duration = null;
	protected int $added = 0;
	/** Where the viewer stopped, in seconds; null once watched to the end */
	protected ?int $position = null;
	protected ?int $watchedAt = null;
	/** The followed channel it came in from; null for a video added by link */
	protected ?int $channelSubId = null;
	/** When YouTube published it, when its channel's feed said */
	protected ?int $published = null;

	public function __construct() {
		$this->addType('duration', 'integer');
		$this->addType('added', 'integer');
		$this->addType('position', 'integer');
		$this->addType('watchedAt', 'integer');
		$this->addType('channelSubId', 'integer');
		$this->addType('published', 'integer');
	}

	/**
	 * @return array{id: int, videoId: string, title: ?string, channelName: ?string, channelUrl: ?string, thumbnail: ?string, duration: ?int, added: int, position: ?int, watchedAt: ?int, channel: ?int, published: ?int, url: string}
	 */
	#[\Override]
	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'videoId' => $this->videoId,
			'title' => $this->title,
			'channelName' => $this->channelName,
			'channelUrl' => $this->channelUrl,
			'thumbnail' => $this->thumbnailUrl,
			'duration' => $this->duration,
			'added' => $this->added,
			'position' => $this->position,
			'watchedAt' => $this->watchedAt,
			'channel' => $this->channelSubId,
			'published' => $this->published,
			'url' => 'https://www.youtube.com/watch?v=' . $this->videoId,
		];
	}
}
