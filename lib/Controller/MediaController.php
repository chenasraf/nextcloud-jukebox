<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\Service\MediaResolver;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * @psalm-api The router calls the actions
 */
class MediaController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private MediaResolver $resolver,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * What picked things hold, ready to play or put in a playlist
	 *
	 * Songs, episodes, videos, YouTube videos, stations and audiobook chapters
	 * come back as they are; albums, artists and genres as their songs,
	 * audiobooks as their chapters, and the user's own playlists as their items.
	 *
	 * @param list<array{type: string, id: string|int}> $items Each by type (track, podcast or episode, video, youtube, radio, chapter, album, artist, genre, audiobook, playlist) and id: a station's Radio Browser UUID, a chapter's "bookId:position", an album's "albumArtist|album", an artist's or genre's name
	 * @return JSONResponse<Http::STATUS_OK, array{items: list<array{type: string, media: array<string, mixed>}>}, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED, array{message: string}, array{}>
	 *
	 * 200: What the items hold, in order; anything gone or unknown is left out
	 * 401: Not signed in
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/media/resolve')]
	public function resolve(array $items = []): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}
		// What the request sent, whatever the declared shape says
		/** @var mixed $sent */
		$sent = $items;
		$picks = [];
		/** @var mixed $item */
		foreach (is_array($sent) ? $sent : [] as $item) {
			/** @var mixed $type */
			$type = is_array($item) ? ($item['type'] ?? null) : null;
			/** @var mixed $id */
			$id = is_array($item) ? ($item['id'] ?? null) : null;
			if (is_string($type) && (is_string($id) || is_int($id))) {
				$picks[] = ['type' => $type, 'id' => (string)$id];
			}
		}
		return new JSONResponse(['items' => $this->resolver->resolve($user->getUID(), $picks)]);
	}
}
