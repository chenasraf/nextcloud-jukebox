<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Search;

use OCA\Jukebox\AppInfo\Application;
use OCA\Jukebox\Service\SearchService;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Search\IProvider;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;
use OCP\Search\SearchResultEntry;

/**
 * Jukebox results in Nextcloud's unified search (the top bar's search).
 */
class JukeboxSearchProvider implements IProvider {
	public function __construct(
		private SearchService $search,
		private IURLGenerator $urlGenerator,
		private IL10N $l10n,
	) {
	}

	#[\Override]
	public function getId(): string {
		return Application::APP_ID;
	}

	#[\Override]
	public function getName(): string {
		return $this->l10n->t('Jukebox');
	}

	#[\Override]
	public function getOrder(string $route, array $routeParameters): int {
		// First while you're in Jukebox, after the core apps elsewhere
		return str_starts_with($route, Application::APP_ID . '.') ? -1 : 50;
	}

	#[\Override]
	public function search(IUser $user, ISearchQuery $query): SearchResult {
		$limit = $query->getLimit();
		// Unified search pages by offset; each kind is capped, so one page holds them all
		if ($query->getCursor() !== null) {
			return SearchResult::complete($this->getName(), []);
		}
		$appUrl = rtrim($this->urlGenerator->linkToRoute('jukebox.page.index'), '/');
		$labels = [
			'track' => $this->l10n->t('Track'),
			'album' => $this->l10n->t('Album'),
			'artist' => $this->l10n->t('Artist'),
			'podcast' => $this->l10n->t('Podcast'),
			'episode' => $this->l10n->t('Podcast episode'),
			'audiobook' => $this->l10n->t('Audiobook'),
			'video' => $this->l10n->t('Video'),
			'radio' => $this->l10n->t('Radio station'),
		];

		$entries = [];
		foreach ($this->search->search($user->getUID(), $query->getTerm(), [], max(1, intdiv($limit, 2))) as $result) {
			$label = $labels[$result['type']] ?? '';
			$entries[] = new SearchResultEntry(
				'',
				$result['title'],
				$result['subtitle'] !== null ? $label . ' · ' . $result['subtitle'] : $label,
				$appUrl . $result['path'],
				'icon-jukebox',
			);
		}
		return SearchResult::complete($this->getName(), array_slice($entries, 0, $limit));
	}
}
