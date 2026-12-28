<?php

declare(strict_types=1);

namespace OCA\Jukebox\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * @method string|null getChaptersUrl()
 * @method void setChaptersUrl(?string $url)
 * @method string|null getChapters()
 * @method void setChapters(?string $json)
 * @method int|null getDownloadFileId()
 * @method void setDownloadFileId(?int $fileId)
 * @method bool|null getDownloadSkipped()
 * @method void setDownloadSkipped(?bool $skipped)
 * @method int|null getActionId()
 * @method void setActionId(?int $id)
 * @method int getSubscriptionId()
 * @method void setSubscriptionId(int $id)
 * @method string|null getTitle()
 * @method void setTitle(?string $title)
 * @method string|null getGuid()
 * @method void setGuid(?string $guid)
 * @method \DateTimeInterface|null getPubDate()
 * @method void setPubDate(?\DateTimeInterface $date)
 * @method int|null getDuration()
 * @method void setDuration(?int $duration)
 * @method string|null getMediaUrl()
 * @method void setMediaUrl(?string $url)
 * @method string|null getDescription()
 * @method void setDescription(?string $desc)
 * @method string|null getUserId()
 * @method void setUserId(?string $uid)
 */
class PodcastEpisode extends Entity implements JsonSerializable {
	protected ?int $actionId = null;
	protected ?int $subscriptionId = null;
	protected ?string $title = null;
	protected ?string $guid = null;
	protected ?\DateTimeInterface $pubDate = null;
	protected ?int $duration = null;
	protected ?string $mediaUrl = null;
	protected ?string $description = null;
	protected ?string $userId = null;
	/** The downloaded copy in the user's storage */
	protected ?int $downloadFileId = null;
	/** Removed by the listener, or not downloadable: automatic downloads leave it alone */
	protected ?bool $downloadSkipped = false;
	/** The Podcasting 2.0 chapters file the feed links to */
	protected ?string $chaptersUrl = null;
	/** The chapters as JSON, once read from that file or the feed; null while unread */
	protected ?string $chapters = null;

	public function __construct() {
		$this->addType('actionId', 'integer');
		$this->addType('subscriptionId', 'integer');
		$this->addType('title', 'string');
		$this->addType('guid', 'string');
		$this->addType('pubDate', 'datetime');
		$this->addType('duration', 'integer');
		$this->addType('mediaUrl', 'string');
		$this->addType('description', 'string');
		$this->addType('userId', 'string');
		$this->addType('downloadFileId', 'integer');
		$this->addType('downloadSkipped', 'boolean');
		$this->addType('chaptersUrl', 'string');
		$this->addType('chapters', 'string');
	}

	#[\Override]
	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'action_id' => $this->getActionId(),
			'subscription_id' => $this->getSubscriptionId(),
			'title' => $this->getTitle(),
			'guid' => $this->getGuid(),
			'pub_date' => $this->getPubDate()?->format(DATE_ATOM),
			'duration' => $this->getDuration(),
			'media_url' => $this->getMediaUrl(),
			'description' => $this->getDescription(),
			'user_id' => $this->getUserId(),
		];
	}
}
