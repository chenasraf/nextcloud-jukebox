<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox;

/**
 * Shapes shared by API responses. The OpenAPI extractor reads them from here.
 *
 * @psalm-type JukeboxBookSummary = array{
 *   id: int,
 *   title: string,
 *   author: ?string,
 *   narrator: ?string,
 *   series: ?string,
 *   seriesIndex: ?string,
 *   duration: int,
 *   hasCover: bool,
 *   progressMs: ?int,
 *   progressUpdated: ?int,
 *   added: ?int,
 *   folderPath: string,
 * }
 *
 * @psalm-type JukeboxBookmark = array{
 *   id: int,
 *   fileIndex: int,
 *   positionMs: int,
 *   note: ?string,
 *   created: int,
 * }
 *
 * @psalm-type JukeboxLyrics = array{
 *   source: 'file'|'embedded',
 *   synced: bool,
 *   lines: list<array{time: ?int, text: string}>,
 * }
 *
 * @psalm-type JukeboxPlaylistSummary = array{
 *   covers: list<string>,
 *   id: int,
 *   name: string,
 *   description: ?string,
 *   items: int,
 *   updated: int,
 *   lastIndex: int,
 *   rules: ?array<string, mixed>,
 *   shared: bool,
 *   ownerName: ?string,
 * }
 *
 * @psalm-type JukeboxSearchResult = array{
 *   type: string,
 *   id: string,
 *   title: string,
 *   subtitle: ?string,
 *   path: string,
 * }
 *
 * @psalm-type JukeboxPodcastSubscription = array{
 *   id: int,
 *   subscription_id: ?int,
 *   title: ?string,
 *   author: ?string,
 *   description: ?string,
 *   url: ?string,
 *   user_id: ?string,
 *   subscribed: bool,
 *   image: ?string,
 *   updated: ?string,
 *   episode_order: string,
 *   last_fetched_at: ?int,
 *   last_fetch_error: ?string,
 *   last_fetch_error_reason: ?string,
 *   auto_download: bool,
 *   keep_latest: int,
 *   skip_intro: int,
 *   notify_new_episodes: bool,
 *   favorited: bool,
 *   groups: list<string>,
 *   hide_played: bool,
 * }
 *
 * @psalm-type JukeboxPodcastEpisode = array{
 *   id: int,
 *   action_id: ?int,
 *   subscription_id: ?int,
 *   title: ?string,
 *   guid: ?string,
 *   pub_date: ?string,
 *   duration: ?int,
 *   media_url: ?string,
 *   description: ?string,
 *   user_id: ?string,
 *   image: ?string,
 *   played: bool,
 *   position: ?int,
 *   last_played_at: ?int,
 *   downloaded: bool,
 *   podcast_title: ?string,
 * }
 *
 * @psalm-type JukeboxYouTubeVideo = array{
 *   id: int,
 *   videoId: string,
 *   title: ?string,
 *   channelName: ?string,
 *   channelUrl: ?string,
 *   thumbnail: ?string,
 *   duration: ?int,
 *   added: int,
 *   position: ?int,
 *   watchedAt: ?int,
 *   channel: ?int,
 *   published: ?int,
 *   url: string,
 * }
 *
 * @psalm-type JukeboxYouTubeChannel = array{
 *   id: int,
 *   channelId: string,
 *   title: ?string,
 *   thumbnail: ?string,
 *   url: string,
 *   added: int,
 *   lastChecked: ?int,
 *   lastError: ?string,
 *   notifyNewVideos: bool,
 * }
 *
 * @psalm-type JukeboxDirectoryPodcast = array{
 *   id: int,
 *   title: string,
 *   author: ?string,
 *   feed_url: string,
 *   image: ?string,
 *   genres: list<string>,
 *   episode_count: ?int,
 *   subscribed: bool,
 * }
 */
class ResponseDefinitions {
}
