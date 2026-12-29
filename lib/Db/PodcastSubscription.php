<?php

declare(strict_types=1);

namespace OCA\Jukebox\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * @method int|null getAutoDownloadSince()
 * @method void setAutoDownloadSince(?int $since)
 * @method int getKeepLatest()
 * @method void setKeepLatest(int $count)
 * @method int getSkipIntro()
 * @method void setSkipIntro(int $seconds)
 * @method bool getNotifyNewEpisodes()
 * @method void setNotifyNewEpisodes(bool $notify)
 * @method int|null getSubscriptionId()
 * @method void setSubscriptionId(?int $id)
 * @method string|null getTitle()
 * @method void setTitle(?string $title)
 * @method string|null getAuthor()
 * @method void setAuthor(?string $author)
 * @method string|null getDescription()
 * @method void setDescription(?string $desc)
 * @method string|null getUrl()
 * @method void setUrl(?string $url)
 * @method string|null getUserId()
 * @method void setUserId(?string $uid)
 * @method string|null getImage()
 * @method void setImage(?string $image)
 * @method bool getSubscribed()
 * @method void setSubscribed(bool $value)
 * @method \DateTimeInterface|null getUpdated()
 * @method void setUpdated(\DateTimeInterface $dt)
 * @method string getEpisodeOrder()
 * @method void setEpisodeOrder(string $order)
 * @method int|null getGpodderSyncedAt()
 * @method void setGpodderSyncedAt(?int $time)
 * @method int|null getLastFetchedAt()
 * @method void setLastFetchedAt(?int $time)
 * @method string|null getEtag()
 * @method void setEtag(?string $etag)
 * @method string|null getLastModified()
 * @method void setLastModified(?string $lastModified)
 * @method string|null getLastFetchError()
 * @method void setLastFetchError(?string $error)
 * @method bool getHidePlayed()
 * @method void setHidePlayed(bool $hide)
 * @method bool getFavorited()
 * @method void setFavorited(bool $favorited)
 */
class PodcastSubscription extends Entity implements JsonSerializable {
	use UserGroups;

	public const ORDER_NEWEST = 'newest';
	public const ORDER_OLDEST = 'oldest';
	public const ORDERS = [self::ORDER_NEWEST, self::ORDER_OLDEST];

	protected ?int $subscriptionId = null;
	protected ?string $title = null;
	protected ?string $author = null;
	protected ?string $description = null;
	protected ?string $url = null;
	protected ?string $userId = null;
	protected ?string $image = null;
	protected bool $subscribed = true;
	protected string $episodeOrder = self::ORDER_NEWEST;
	/** When the subscribed state last reached gPodder Sync; null while a change is unsent */
	protected ?int $gpodderSyncedAt = null;
	/** When the feed was last checked, whether or not it had changed */
	protected ?int $lastFetchedAt = null;
	/** The feed server's validators from the last download, sent back to ask "changed since?" */
	protected ?string $etag = null;
	protected ?string $lastModified = null;
	/** Why the last check failed; null after a good one */
	protected ?string $lastFetchError = null;
	protected ?\DateTimeInterface $updated = null;
	/** New episodes published from then on download by themselves; null when off */
	protected ?int $autoDownloadSince = null;
	/** Played downloads past the newest this many are removed; 0 keeps them all */
	protected int $keepLatest = 0;
	/** Seconds into an episode it starts at, the first time it plays */
	protected int $skipIntro = 0;
	/** Tell the listener when new episodes come out; opt-in */
	protected bool $notifyNewEpisodes = false;
	protected bool $favorited = false;
	/** The podcast's page leaves out played episodes */
	protected bool $hidePlayed = false;
	/** The listener's own groups for the podcast, as a JSON list */
	protected ?string $userGroups = null;

	public function __construct() {
		$this->addType('subscriptionId', 'integer');
		$this->addType('title', 'string');
		$this->addType('author', 'string');
		$this->addType('description', 'string');
		$this->addType('url', 'string');
		$this->addType('userId', 'string');
		$this->addType('image', 'blob');
		$this->addType('subscribed', 'boolean');
		$this->addType('updated', 'datetime');
		$this->addType('episodeOrder', 'string');
		$this->addType('gpodderSyncedAt', 'integer');
		$this->addType('lastFetchedAt', 'integer');
		$this->addType('etag', 'string');
		$this->addType('lastModified', 'string');
		$this->addType('lastFetchError', 'string');
		$this->addType('autoDownloadSince', 'integer');
		$this->addType('keepLatest', 'integer');
		$this->addType('skipIntro', 'integer');
		$this->addType('notifyNewEpisodes', 'boolean');
		$this->addType('favorited', 'boolean');
		$this->addType('hidePlayed', 'boolean');
		$this->addType('userGroups', 'string');
	}

	#[\Override]
	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'subscription_id' => $this->getSubscriptionId(),
			'title' => $this->getTitle(),
			'author' => $this->getAuthor(),
			'description' => $this->getDescription(),
			'url' => $this->getUrl(),
			'user_id' => $this->getUserId(),
			'subscribed' => $this->getSubscribed(),
			'image' => $this->getImage(),
			'updated' => $this->getUpdated()?->format(DATE_ATOM),
			'episode_order' => $this->getEpisodeOrder(),
		];
	}
}
