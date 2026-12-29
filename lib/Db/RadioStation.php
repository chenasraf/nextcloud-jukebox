<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use JsonSerializable;
use OCA\Jukebox\Service\StationArtwork;
use OCP\AppFramework\Db\Entity;

/**
 * @method string getRemoteUuid()
 * @method void setRemoteUuid(string $remoteUuid)
 * @method string getName()
 * @method void setName(string $name)
 * @method string getStreamUrl()
 * @method void setStreamUrl(string $streamUrl)
 * @method string|null getHomepage()
 * @method void setHomepage(?string $homepage)
 * @method string|null getFavicon()
 * @method void setFavicon(?string $favicon)
 * @method string|null getCountry()
 * @method void setCountry(?string $country)
 * @method string|null getState()
 * @method void setState(?string $state)
 * @method string|null getLanguage()
 * @method void setLanguage(?string $language)
 * @method int|null getBitrate()
 * @method void setBitrate(?int $bitrate)
 * @method string|null getCodec()
 * @method void setCodec(?string $codec)
 * @method string|null getTags()
 * @method void setTags(?string $tags)
 * @method string|null getRawData()
 * @method void setRawData(?string $rawData)
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method int getLastUpdated()
 * @method void setLastUpdated(int $lastUpdated)
 * @method bool isFavorited()
 * @method void setFavorited(bool $favorited)
 */
class RadioStation extends Entity implements JsonSerializable {
	use UserGroups;

	protected string $remoteUuid = '';
	protected string $name = '';
	protected string $streamUrl = '';
	protected ?string $homepage = null;
	protected ?string $favicon = null;
	protected ?string $country = null;
	protected ?string $state = null;
	protected ?string $language = null;
	protected ?int $bitrate = null;
	protected ?string $codec = null;
	protected ?string $tags = null;
	protected ?string $rawData = null;
	protected string $userId = '';
	protected int $lastUpdated = 0;
	protected bool $favorited = false;
	/** The listener's own groups for the station, as a JSON list */
	protected ?string $userGroups = null;

	public function __construct() {
		$this->addType('remoteUuid', 'string');
		$this->addType('name', 'string');
		$this->addType('streamUrl', 'string');
		$this->addType('homepage', 'string');
		$this->addType('favicon', 'blob');
		$this->addType('country', 'string');
		$this->addType('state', 'string');
		$this->addType('language', 'string');
		$this->addType('bitrate', 'integer');
		$this->addType('codec', 'string');
		$this->addType('tags', 'string');
		$this->addType('rawData', 'string');
		$this->addType('userId', 'string');
		$this->addType('lastUpdated', 'integer');
		$this->addType('favorited', 'boolean');
		$this->addType('userGroups', 'string');
	}

	/**
	 * Copy the fields a request or Radio Browser gives, skipping missing ones and
	 * anything of the wrong type
	 *
	 * @param array<array-key, mixed> $data Keyed like jsonSerialize()
	 * @return bool Whether anything was set
	 */
	public function fill(array $data): bool {
		$text = static fn (mixed $v): ?string => is_string($v) ? $v : (is_int($v) || is_float($v) ? (string)$v : null);
		$set = false;
		foreach (['name' => 'setName', 'streamUrl' => 'setStreamUrl'] as $key => $setter) {
			$value = $text($data[$key] ?? null);
			if ($value !== null) {
				$this->$setter($value);
				$set = true;
			}
		}
		foreach (['homepage' => 'setHomepage', 'country' => 'setCountry', 'state' => 'setState', 'language' => 'setLanguage', 'codec' => 'setCodec', 'tags' => 'setTags'] as $key => $setter) {
			if (array_key_exists($key, $data)) {
				$this->$setter($text($data[$key]));
				$set = true;
			}
		}
		if (array_key_exists('bitrate', $data)) {
			/** @var mixed $bitrate */
			$bitrate = $data['bitrate'];
			$this->setBitrate(is_numeric($bitrate) ? (int)$bitrate : null);
			$set = true;
		}
		return $set;
	}

	/**
	 * The station's picture as an address an image can load: stored as a data
	 * URL, or as the image's bytes by imports that predate that
	 */
	public function getPictureUrl(): ?string {
		/** @var mixed $favicon */
		$favicon = $this->favicon;
		// PostgreSQL hands a blob over as a stream, which reads only once
		if (is_resource($favicon)) {
			$favicon = stream_get_contents($favicon);
			$this->favicon = is_string($favicon) ? $favicon : null;
		}
		if (!is_string($favicon) || $favicon === '') {
			return null;
		}
		return str_starts_with($favicon, 'data:') ? $favicon : StationArtwork::dataUrl($favicon);
	}

	/**
	 * @return array<string, mixed>
	 */
	#[\Override]
	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'remoteUuid' => $this->remoteUuid,
			'name' => $this->name,
			'streamUrl' => $this->streamUrl,
			'homepage' => $this->homepage,
			'favicon' => $this->getPictureUrl(),
			'country' => $this->country,
			'state' => $this->state,
			'language' => $this->language,
			'bitrate' => $this->bitrate,
			'codec' => $this->codec,
			'tags' => $this->tags,
			'rawData' => $this->rawData,
			'userId' => $this->userId,
			'lastUpdated' => $this->lastUpdated,
			'favorited' => $this->favorited,
			'groups' => $this->getGroups(),
		];
	}
}
