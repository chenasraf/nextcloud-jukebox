<?php

declare(strict_types=1);
// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Db;

/**
 * The listener's own groups for something they keep ("Morning", "Jazz"…),
 * stored as a JSON list in the entity's `userGroups` field
 *
 * @method string|null getUserGroups()
 * @method void setUserGroups(?string $json)
 */
trait UserGroups {
	/** @return list<string> */
	public function getGroups(): array {
		/** @var mixed $groups */
		$groups = json_decode($this->getUserGroups() ?? '[]', true);
		return is_array($groups) ? array_values(array_filter($groups, 'is_string')) : [];
	}

	/**
	 * Trimmed, each once whatever its case, at most 20 of up to 40 characters
	 *
	 * @param array<array-key, mixed> $groups
	 */
	public function setGroups(array $groups): void {
		$clean = [];
		foreach ($groups as $group) {
			if (!is_string($group)) {
				continue;
			}
			$group = mb_substr(trim((string)preg_replace('/\s+/u', ' ', $group)), 0, 40);
			if ($group !== '' && !isset($clean[mb_strtolower($group)])) {
				$clean[mb_strtolower($group)] = $group;
			}
		}
		$clean = array_slice(array_values($clean), 0, 20);
		$this->setUserGroups($clean === [] ? null : (string)json_encode($clean));
	}
}
