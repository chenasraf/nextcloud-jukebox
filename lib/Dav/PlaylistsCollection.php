<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Dav;

use OCA\Jukebox\Db\PlaylistMapper;
use OCA\Jukebox\Service\PlaylistService;
use OCA\Jukebox\Service\PodcastDownloader;
use OCP\IURLGenerator;
use OCP\IUserSession;
use Sabre\DAV\Collection;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\Exception\NotFound;
use Sabre\DAV\INode;

/**
 * The signed-in user's playlists as M3U8 files, at remote.php/dav/jukebox-playlists/,
 * so other players can open them straight from the server. Songs and videos in
 * them point at the user's own WebDAV files.
 */
class PlaylistsCollection extends Collection {
	public function __construct(
		private IUserSession $userSession,
		private PlaylistMapper $playlists,
		private PlaylistService $service,
		private IURLGenerator $urls,
	) {
	}

	#[\Override]
	public function getName() {
		return 'jukebox-playlists';
	}

	/**
	 * @return list<INode>
	 */
	#[\Override]
	public function getChildren() {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new Forbidden('Not signed in');
		}
		$userId = $user->getUID();
		$filesBase = $this->urls->getAbsoluteURL('/remote.php/dav/files/' . rawurlencode($userId) . '/');

		$files = [];
		$taken = [];
		foreach ($this->playlists->findAllFor($userId) as $playlist) {
			$name = PodcastDownloader::safeName($playlist->getName(), 'Playlist');
			// Two playlists can share a name; a file name can't
			if (isset($taken[mb_strtolower($name)])) {
				$name .= ' (' . $playlist->getId() . ')';
			}
			$taken[mb_strtolower($name)] = true;
			$files[] = new PlaylistFile($name . '.m3u8', $playlist, fn () => $this->service->m3uFor($userId, $playlist, $filesBase));
		}
		return $files;
	}

	#[\Override]
	public function getChild($name) {
		foreach ($this->getChildren() as $child) {
			if ($child->getName() === $name) {
				return $child;
			}
		}
		throw new NotFound('No playlist called ' . $name);
	}
}
