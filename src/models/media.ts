export interface Track {
  id: number
  path: string
  title: string | null
  trackNumber: number | null
  discNumber: number | null
  replayGainTrack: number | null
  replayGainAlbum: number | null
  artist: string | null
  album: string | null
  albumArtist: string | null
  duration: number | null
  albumArt: string | null
  genre: string | null
  year: number | null
  bitrate: number | null
  codec: string | null
  userId: string
  mtime: number
  remoteUuid: string | null
  homepage: string | null
  favicon: string | null
  country: string | null
  state: string | null
  language: string | null
}

export interface PodcastSubscription {
  id: number
  subscription_id: number | null
  title: string | null
  author: string | null
  description: string | null
  url: string | null
  user_id: string | null
  image: string | null
  subscribed: boolean
  updated: string
  episode_order: EpisodeOrder
  /** When the feed was last checked (Unix seconds), null if never */
  last_fetched_at: number | null
  /** Why the last check failed, null after a good one */
  last_fetch_error: string | null
  /** The kind of failure in `last_fetch_error`, to explain it in plain words */
  last_fetch_error_reason: FeedErrorReason | null
  /** Episodes published from when this was turned on download by themselves */
  auto_download: boolean
  /** Played downloads past the newest this many are removed; 0 keeps them all */
  keep_latest: number
  /** Seconds an episode starts at the first time it plays */
  skip_intro: number
  /** A notification comes when new episodes are out */
  notify_new_episodes: boolean
  favorited: boolean
  /** The listener's own groups for the podcast */
  groups: string[]
  /** The podcast's page leaves out played episodes */
  hide_played: boolean
}

export type FeedErrorReason =
  | 'unreachable'
  | 'timeout'
  | 'host_not_found'
  | 'not_found'
  | 'denied'
  | 'server_error'
  | 'not_a_feed'
  | 'secure_connection'
  | 'no_public_feed'
  | 'other'

/** A podcast from the podcast directory, which may not be subscribed to */
export interface DirectoryPodcast {
  id: number
  title: string
  author: string | null
  feed_url: string
  image: string | null
  genres: string[]
  episode_count: number | null
  subscribed: boolean
}

/** The order a podcast's episodes are listed in, which also decides its next episode */
export type EpisodeOrder = 'newest' | 'oldest'

export interface PodcastEpisode {
  id: number
  action_id: number | null
  subscription_id: number | null
  title: string | null
  guid: string | null
  pub_date: string | null
  duration: number | null
  media_url: string | null
  description: string | null
  user_id: string | null
  image: string | null
  /** Listened to the end, or marked played */
  played: boolean
  /** Seconds into the episode at the latest play, null if never played */
  position: number | null
  /** When the latest play happened (Unix seconds), null if never played */
  last_played_at: number | null
  /** Has a downloaded copy in the listener's files */
  downloaded: boolean
  /** The podcast it's from */
  podcast_title: string | null
}

export interface RadioStation {
  /** Null for a station from radio-browser the listener hasn't saved */
  id: number | null
  remoteUuid: string
  name: string
  streamUrl: string
  homepage: string | null
  country: string | null
  state: string | null
  language: string | null
  tags: string | null
  codec: string | null
  bitrate: number | null
  favicon: string | null
  rawData: string | null
  favorited: boolean
  lastUpdated: number
  /** The listener's own groups for the station */
  groups: string[]
}

export interface Album {
  album: string
  albumArtist: string
  year: number | null
  cover: string | null
  genre: string | null
  tracks: Track[]
}

export interface PlaylistSummary {
  id: number
  name: string
  description: string | null
  items: number
  updated: number
  /** The item last played, to carry on from */
  lastIndex: number
  /** A smart playlist's rules; null for one of chosen items */
  rules: SmartRules | null
  /** Someone else's playlist, shared with you: read-only */
  shared: boolean
  /** Whose it is, for a shared playlist */
  ownerName: string | null
}

export interface SmartRules {
  type: 'track' | 'podcast' | 'video'
  genre: string | null
  artist: string | null
  yearFrom: number | null
  yearTo: number | null
  addedWithinDays: number | null
  unplayedOnly: boolean
  sort: 'newest' | 'title' | 'random'
  limit: number
}

export interface PlaylistEntry {
  itemId: number
  type: 'track' | 'podcast' | 'video' | 'youtube' | 'radio' | 'chapter'
  /** A station nobody saved has no id; one Radio Browser stopped listing is `unavailable` */
  media: Record<string, unknown> & { id: number | string | null; unavailable?: boolean }
}

export interface AudiobookSummary {
  id: number
  title: string
  author: string | null
  narrator: string | null
  series: string | null
  seriesIndex: string | null
  duration: number
  hasCover: boolean
  /** How far into the book the listener is, or null if never started */
  progressMs: number | null
  /** The book's folder in the listener's storage */
  folderPath: string
}

export interface AudiobookBookmark {
  id: number
  fileIndex: number
  positionMs: number
  note: string | null
  created: number
}

export interface AudiobookProgress {
  fileIndex: number
  positionMs: number
  bookPositionMs: number
  updated: number
}

export interface AudiobookChapter {
  position: number
  title: string | null
  fileIndex: number
  startMs: number
  durationMs: number
}

export interface AudiobookDetails {
  book: AudiobookSummary
  files: { index: number; name: string }[]
  chapters: AudiobookChapter[]
  progress: AudiobookProgress | null
  /** The positions of the chapters listened to */
  listened: number[]
}

export interface Genre {
  name: string
  trackCount: number
  cover: string | null
}

export interface GenreDetails {
  name: string
  tracks: Track[]
}

/** An artist as the Artists page lists it */
export interface ArtistSummary {
  name: string
  cover: string | null
  genre: string | null
  trackCount: number
  /** When the artist's newest file last changed (Unix seconds) */
  added: number
}

export interface Artist {
  name: string
  cover: string | null
  genre: string | null
  albums: Album[]
  tracks: Track[]
}

export interface Video {
  id: number
  path: string
  title: string | null
  duration: number | null
  thumbnail: string | null
  genre: string | null
  year: number | null
  bitrate: number | null
  width: number | null
  height: number | null
  videoCodec: string | null
  audioCodec: string | null
  framerate: number | null
  userId: string
  mtime: number
  favorited: boolean
  /** The show, season and episode, when the file's name or folders say */
  series: string | null
  season: number | null
  episode: number | null
  episodeTitle: string | null
  /** Where the viewer stopped, in seconds; null if not started or watched to the end */
  position: number | null
  watchedAt: number | null
}

/** A YouTube video the listener added; it plays in YouTube's embedded player */
export interface YouTubeVideo {
  id: number
  videoId: string
  title: string | null
  channelName: string | null
  channelUrl: string | null
  thumbnail: string | null
  /** Seconds, known once the video has played */
  duration: number | null
  added: number
  /** Where the viewer stopped, in seconds; null if not started or watched to the end */
  position: number | null
  watchedAt: number | null
  /** The followed channel it came in from; null for a video added by link */
  channel: number | null
  /** When YouTube published it (Unix seconds), when its channel's feed said */
  published: number | null
  /** The video's page on YouTube */
  url: string
}

/** A YouTube channel the listener follows */
export interface YouTubeChannel {
  id: number
  /** YouTube's UC… id */
  channelId: string
  title: string | null
  thumbnail: string | null
  url: string
  added: number
  lastChecked: number | null
  /** Why its feed couldn't be read last time; null after a good read */
  lastError: string | null
  /** A notification comes when it publishes; opt-in */
  notifyNewVideos: boolean
}
