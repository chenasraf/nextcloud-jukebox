<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * @method string getUserId()
 * @method void setUserId($value)
 * @method string getUrl()
 * @method void setUrl($value)
 * @method bool getSubscribed()
 * @method void setSubscribed($value)
 * @method string getUpdated()
 * @method void setUpdated(string $value)
 */
class GpodderPodcastSubscription extends Entity implements JsonSerializable {
	protected $userId = '';
	protected $url = '';
	protected $subscribed = false;
	/**
	 * A timestamp column in gpoddersync, kept as its text ("Y-m-d H:i:s") so it
	 * can be stored as an import marker and compared back without time zone shifts.
	 */
	protected $updated = '';

	public function __construct() {
		$this->addType('userId', 'string');
		$this->addType('url', 'string');
		$this->addType('subscribed', 'bool');
		$this->addType('updated', 'string');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'url' => $this->getUrl(),
			'subscribed' => $this->getSubscribed(),
			'updated' => $this->getUpdated(),
		];
	}
}
