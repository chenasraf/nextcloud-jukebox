import { ref, computed, reactive, shallowRef, watch } from 'vue'
import { axios } from '@/axios'
import { showError, showInfo } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import type { Track, PodcastEpisode, RadioStation } from '@/models/media'

type MediaType = 'track' | 'podcast' | 'radio' | 'video' | 'youtube' | 'audiobook'

// Base media type
export interface Playable {
  id: number | string
  type: MediaType
  duration?: number | null
  [key: string]: unknown
}

export function trackToPlayable(track: Track): Playable {
  return { type: 'track', ...track }
}

export function podcastEpisodeToPlayable(episode: PodcastEpisode): Playable {
  return { type: 'podcast', ...episode }
}

export function radioStationToPlayable(station: RadioStation): Playable {
  // A station nobody saved has no id of its own; its radio-browser id keeps it
  // apart from other unsaved stations in the queue
  return { type: 'radio', ...station, id: station.id ?? station.remoteUuid }
}

export function toPlayable<T extends Track | PodcastEpisode | RadioStation | Playable>(
  media: T,
): Playable {
  if ('trackNumber' in media) {
    return trackToPlayable(media as Track)
  } else if ('guid' in media) {
    return podcastEpisodeToPlayable(media as PodcastEpisode)
  } else if ('remoteUuid' in media) {
    return radioStationToPlayable(media as RadioStation)
  }
  throw new Error('Unsupported media type')
}

// Two elements, so the next song can load while one plays and take over the
// moment it ends, or fade in over it. `audio` is whichever one is playing.
const players = [new Audio(), new Audio()]
for (const el of players) el.preload = 'auto'
let audio = players[0]!

/** The listener's own volume and mute, kept between visits */
const VOLUME_KEY = 'jukebox.volume'
const MUTED_KEY = 'jukebox.muted'
const storedVolume = Number(localStorage.getItem(VOLUME_KEY) ?? '1')
const volume = ref(Number.isFinite(storedVolume) ? Math.min(1, Math.max(0, storedVolume)) : 1)
const muted = ref(localStorage.getItem(MUTED_KEY) === '1')
/** Each element's level before the listener's volume: ReplayGain times any fade */
const levels = new WeakMap<HTMLAudioElement, number>()

function setLevel(el: HTMLAudioElement, level: number) {
  levels.set(el, level)
  el.volume = Math.min(1, Math.max(0, level * volume.value))
}

function setVolume(value: number) {
  volume.value = Math.min(1, Math.max(0, value))
  if (volume.value > 0) muted.value = false
}

function toggleMute() {
  muted.value = !muted.value
}

watch(volume, (value) => {
  localStorage.setItem(VOLUME_KEY, String(value))
  for (const el of players) setLevel(el, levels.get(el) ?? 1)
})
watch(
  muted,
  (value) => {
    localStorage.setItem(MUTED_KEY, value ? '1' : '0')
    for (const el of players) el.muted = value
  },
  { immediate: true },
)
const isPlaying = ref(false)
const queue = ref<Playable[]>([])
const currentIndex = ref(-1)
const loading = ref(false)
const currentTime = ref(0)
const duration = ref(0)
const awaitingSeekResume = ref(false)
const resumePosition = ref(0)
let seekInProgress = false
const suppressTimeUpdate = ref(false)

/** A player outside the audio elements: video.js for videos, YouTube's own for YouTube videos */
interface ExternalPlayer {
  play: () => Promise<void>
  pause: () => void
  paused: () => boolean
  /** Players without it follow `currentTime` instead */
  seek?: (seconds: number) => void
}
let externalPlayerController: ExternalPlayer | null = null

/** Videos play in their own player, not the audio elements */
function isExternal(media: Playable | null | undefined): boolean {
  return media?.type === 'video' || media?.type === 'youtube'
}

const currentMedia = computed(() =>
  currentIndex.value >= 0 ? (queue.value[currentIndex.value] ?? null) : null,
)

const streamPaths: Record<string, (_media: Playable) => string> = {
  track: (media) => `/music/tracks/${media.id}/stream`,
  podcast: (media) => `/podcasts/episodes/${media.id}/stream`,
  radio: (media) => `/radio/${media.remoteUuid}/stream`,
  video: (media) => `/video/${media.id}/stream`,
  audiobook: (media) => `/audiobooks/${media.bookId}/files/${media.fileIndex}/stream`,
}

function getStreamUrl(media: Playable): string {
  // Items of a playlist shared with you stream through the share
  const shared = typeof media.streamPath === 'string' ? media.streamPath : null
  const pathResolver = streamPaths[media.type]
  if (!shared && !pathResolver) {
    throw new Error(`Unsupported media type: ${media.type}`)
  }
  const baseUrl = axios.defaults.baseURL + (shared ?? pathResolver!(media))

  // Add cache-busting for radio streams to ensure fresh content
  if (media.type === 'radio') {
    const separator = baseUrl.includes('?') ? '&' : '?'
    return `${baseUrl}${separator}_t=${Date.now()}`
  }

  return baseUrl
}

function trackAction(
  media: Playable,
  action: 'play' | 'pause' | 'complete' | 'resume' | 'progress',
) {
  // Someone else's episode, from a shared playlist: not yours to mark played
  if (media.shared) return
  const endpoints: Record<
    MediaType,
    { path: string; data: (media: Playable) => unknown } | undefined
  > = {
    podcast: {
      path: '/podcasts/track',
      data: (media: Playable) => ({
        id: media.id,
        guid: media.guid,
        action,
        timestamp: Math.floor(Date.now() / 1000),
        position: Math.floor(currentTime.value),
        total: Math.floor(duration.value),
        device: 'web',
      }),
    },
    track: undefined,
    radio: undefined,
    video: undefined,
    youtube: undefined,
    audiobook: undefined,
  }

  if (!endpoints[media.type]) return 0

  const endpoint = endpoints[media.type]!

  axios
    .post(endpoint.path, endpoint.data(media))
    .catch((err) => console.warn('Tracking failed:', err))
}

const AUDIOBOOK_SAVE_INTERVAL_MS = 15_000
let lastAudiobookSave = 0

/**
 * Remember where the listener is in an audiobook.
 *
 * Reads the audio element rather than `currentTime`: when the player switches
 * files, the old file's pause event arrives after the queue already points at
 * the new item, and saving then would pair the new file with the old time.
 *
 * `keepalive` lets the request outlive the page; axios can't set that.
 */
function saveAudiobookProgress(media: Playable | null, keepalive = false) {
  if (!media || media.type !== 'audiobook' || media.shared) return
  if (awaitingSeekResume.value || audio.readyState === 0 || audio.src !== getStreamUrl(media))
    return

  lastAudiobookSave = Date.now()
  const url = `${axios.defaults.baseURL}/audiobooks/${media.bookId}/progress`
  const body = { fileIndex: media.fileIndex, positionMs: Math.floor(audio.currentTime * 1000) }
  if (keepalive) {
    fetch(url, {
      method: 'PUT',
      keepalive: true,
      headers: {
        'Content-Type': 'application/json',
        'OCS-APIRequest': 'true',
        requesttoken: document.head.dataset.requesttoken ?? '',
      },
      body: JSON.stringify(body),
    }).catch(() => {})
    return
  }
  axios.put(url, body).catch((err) => console.warn('Saving audiobook position failed:', err))
}

/** Where an item asked to start, e.g. a chapter inside an audiobook file */
function requestedStart(media: Playable): number {
  return typeof media.startAt === 'number' && media.startAt > 0 ? media.startAt : 0
}

async function getStartPosition(media: Playable): Promise<number> {
  const requested = requestedStart(media)
  if (requested > 0) {
    awaitingSeekResume.value = true
    return requested
  }

  if (media.shared) return 0
  const endpoints: Record<MediaType, ((_media: Playable) => string) | undefined> = {
    podcast: (media) => `/podcasts/episodes/${media.id}/position`,
    track: undefined,
    radio: undefined,
    video: undefined,
    youtube: undefined,
    audiobook: undefined,
  }
  if (!endpoints[media.type]) return 0
  const endpoint = endpoints[media.type]!(media)
  try {
    const response = await axios.get(endpoint)
    const position = response.data.position || 0
    if (position > 0) {
      awaitingSeekResume.value = true
    }
    return position
  } catch (err) {
    console.warn('Failed to get start position:', err)
    return 0
  }
}

/*
 * Radio streams drop: the connection resets, the station restarts, a phone
 * changes networks. While the listener hasn't paused, a dropped station is
 * reconnected with growing pauses between tries.
 */
const RECONNECT_TRIES = 8
const RECONNECT_MAX_DELAY_MS = 30_000
/** A station silent this long while it should be playing counts as dropped */
const STALL_MS = 10_000
const reconnecting = ref(false)
let reconnectTries = 0
let reconnectTimer: number | undefined
let stallTimer: number | undefined
/** The listener paused, so a quiet station is expected */
let pausedByListener = false

function stopReconnecting() {
  window.clearTimeout(reconnectTimer)
  window.clearTimeout(stallTimer)
  reconnectTries = 0
  reconnecting.value = false
}

/** @returns Whether the drop is being handled by reconnecting */
function reconnect(): boolean {
  const media = currentMedia.value
  if (media?.type !== 'radio' || pausedByListener) return false
  window.clearTimeout(stallTimer)
  if (reconnectTries >= RECONNECT_TRIES) {
    stopReconnecting()
    loading.value = false
    isPlaying.value = false
    showError(
      t(
        'jukebox',
        'Lost the connection to {station}',
        { station: String(media.name ?? '') },
        { escape: false },
      ),
    )
    return true
  }
  reconnecting.value = true
  loading.value = true
  const delay = Math.min(RECONNECT_MAX_DELAY_MS, 1000 * 2 ** reconnectTries++)
  window.clearTimeout(reconnectTimer)
  reconnectTimer = window.setTimeout(() => {
    if (currentMedia.value !== media || pausedByListener) return
    audio.src = getStreamUrl(media)
    audio.load()
  }, delay)
  return true
}

async function playMedia(media: Playable) {
  stopReconnecting()
  pausedByListener = false
  finishFade()
  releaseStandby()
  void loadPlaybackSettings()
  const index = queue.value.findIndex((item) => item.id === media.id && item.type === media.type)

  if (index !== -1) {
    currentIndex.value = index
  } else {
    queue.value.push(media)
    currentIndex.value = queue.value.length - 1
  }

  // Videos play in their own player, which follows the queue
  if (isExternal(media)) {
    if (media.type === 'youtube') audio.pause()
    currentTime.value = 0
    duration.value = typeof media.duration === 'number' ? media.duration : 0
    return
  }

  const src = getStreamUrl(media)

  // For radio streams, always reload to get fresh content
  // For other media types, only reload if the source changed
  if (audio.src !== src || media.type === 'radio') {
    audio.pause()
    resumePosition.value = await getStartPosition(media)
    setLevel(audio, gainFor(media))
    audio.src = src
    audio.load()
  } else {
    resumePosition.value = 0
    awaitingSeekResume.value = false
    // Same file already loaded (another chapter of it): jump without reloading
    const requested = requestedStart(media)
    if (requested > 0) {
      audio.currentTime = requested
      currentTime.value = requested
      audio.play().catch((err) => console.warn('Playback failed:', err))
    }
  }

  duration.value = typeof media.duration === 'number' ? media.duration : 0
}

interface PlaybackSettings {
  transition: 'gapless' | 'crossfade'
  crossfadeSeconds: number
  replayGain: 'album' | 'track' | 'off'
}
const playbackSettings: PlaybackSettings = {
  transition: 'gapless',
  crossfadeSeconds: 4,
  replayGain: 'album',
}
let settingsLoaded: Promise<void> | null = null

/** How far the skip buttons jump, in seconds, for each kind of spoken audio */
export const SKIP_SECONDS = [5, 10, 15, 30, 45, 60] as const
export type SkipSeconds = (typeof SKIP_SECONDS)[number]
interface Skips {
  back: SkipSeconds
  forward: SkipSeconds
}
const skips = reactive<Record<'podcast' | 'audiobook', Skips>>({
  podcast: { back: 15, forward: 30 },
  audiobook: { back: 15, forward: 30 },
})
const asSkip = (value: unknown): SkipSeconds | null => {
  const seconds = Number(value)
  return (SKIP_SECONDS as readonly number[]).includes(seconds) ? (seconds as SkipSeconds) : null
}

/** Read the playback settings once per page, and again when the page comes back into view */
function loadPlaybackSettings(force = false): Promise<void> {
  if (settingsLoaded && !force) return settingsLoaded
  settingsLoaded = axios
    .get('/settings')
    .then((res) => {
      const data = res.data ?? {}
      if (data.music_transition === 'gapless' || data.music_transition === 'crossfade') {
        playbackSettings.transition = data.music_transition
      }
      const seconds = Number(data.crossfade_seconds)
      if (seconds > 0) playbackSettings.crossfadeSeconds = seconds
      if (['album', 'track', 'off'].includes(data.replay_gain)) {
        playbackSettings.replayGain = data.replay_gain
      }
      for (const kind of ['podcast', 'audiobook'] as const) {
        skips[kind].back = asSkip(data[`${kind}_skip_back`]) ?? skips[kind].back
        skips[kind].forward = asSkip(data[`${kind}_skip_forward`]) ?? skips[kind].forward
      }
      players.forEach((el) => {
        if (el === audio && !fade) setLevel(el, gainFor(currentMedia.value))
      })
    })
    .catch((err) => console.warn('Loading playback settings failed:', err))
  return settingsLoaded
}
document.addEventListener('visibilitychange', () => {
  if (document.visibilityState === 'visible') loadPlaybackSettings(true)
})

/**
 * The volume that applies a song's ReplayGain. An element can't go above full
 * volume, so songs tagged louder than the reference play at full volume.
 */
function gainFor(media: Playable | null | undefined): number {
  if (!media || media.type !== 'track' || playbackSettings.replayGain === 'off') return 1
  const track = typeof media.replayGainTrack === 'number' ? media.replayGainTrack : null
  const album = typeof media.replayGainAlbum === 'number' ? media.replayGainAlbum : null
  const db = playbackSettings.replayGain === 'album' ? (album ?? track) : (track ?? album)
  return db === null ? 1 : Math.min(1, Math.pow(10, db / 20))
}

/** Songs hand over to the next one; podcasts, audiobooks and radio play one at a time */
function upcomingSong(): Playable | null {
  const current = currentMedia.value
  const index = upcomingIndex.value
  const following = index === null ? undefined : queue.value[index]
  return current?.type === 'track' && following?.type === 'track' ? following : null
}

const PRELOAD_SECONDS = 30
/** The idle element, loaded with the song after the current one */
let prepared: { media: Playable; el: HTMLAudioElement } | null = null
let fade: { from: HTMLAudioElement; fromGain: number; timer: number } | null = null

function standby(): HTMLAudioElement {
  return players[0] === audio ? players[1]! : players[0]!
}

function releaseStandby() {
  const el = standby()
  prepared = null
  if (el.getAttribute('src')) {
    el.pause()
    el.removeAttribute('src')
    el.load()
  }
}

function prepareUpcoming() {
  const song = upcomingSong()
  if (!song) {
    if (prepared) releaseStandby()
    return
  }
  if (prepared?.media === song) return
  const el = standby()
  el.src = getStreamUrl(song)
  setLevel(el, playbackSettings.transition === 'crossfade' ? 0 : gainFor(song))
  el.load()
  prepared = { media: song, el }
}

/** Stop a crossfade where it is: the outgoing song stops, the incoming one plays at its own volume */
function finishFade() {
  if (!fade) return
  window.clearInterval(fade.timer)
  fade.from.pause()
  fade.from.removeAttribute('src')
  fade.from.load()
  fade = null
  setLevel(audio, gainFor(currentMedia.value))
}

/**
 * Make the prepared song the current one, already loaded, so it starts without
 * a gap; with a crossfade it fades in over `fadeSeconds` while the other fades out.
 */
function handOff(fadeSeconds = 0): boolean {
  const song = upcomingSong()
  if (!song || prepared?.media !== song || prepared.el.readyState < 2) return false

  const target = upcomingIndex.value
  if (target === null) return false
  const from = audio
  const fromGain = gainFor(currentMedia.value)
  audio = prepared.el
  prepared = null
  awaitingSeekResume.value = false
  resumePosition.value = 0
  startNewRoundIfDone()
  currentIndex.value = target
  currentTime.value = 0
  duration.value = typeof song.duration === 'number' ? song.duration : audio.duration || 0
  const toGain = gainFor(song)

  if (fadeSeconds > 0) {
    const started = performance.now()
    setLevel(audio, 0)
    fade = {
      from,
      fromGain,
      timer: window.setInterval(() => {
        const progress = Math.min(1, (performance.now() - started) / (fadeSeconds * 1000))
        setLevel(from, fromGain * (1 - progress))
        setLevel(audio, toGain * progress)
        if (progress >= 1) finishFade()
      }, 50),
    }
  } else {
    setLevel(audio, toGain)
    from.pause()
    from.removeAttribute('src')
    from.load()
  }
  audio.play().catch((err) => console.warn('Playing the next song failed:', err))
  return true
}

/** Called as the current song plays: load the next one, and start the crossfade on time */
function approachEnd() {
  if (!Number.isFinite(audio.duration) || audio.duration <= 0 || audio.paused) return
  const remaining = audio.duration - audio.currentTime
  if (remaining <= PRELOAD_SECONDS) prepareUpcoming()
  if (playbackSettings.transition !== 'crossfade' || fade) return
  // A crossfade never takes more than half of either song
  const length = Math.min(
    playbackSettings.crossfadeSeconds,
    audio.duration / 2,
    (prepared?.el.duration || Infinity) / 2,
  )
  if (remaining <= length) handOff(remaining)
}

function playIndex(index: number) {
  if (queue.value[index]) {
    currentIndex.value = index
    playMedia(queue.value[index])
  }
}

/*
 * Shuffle plays the queue in a random order without changing it: each item
 * once a round, the next one picked ahead so it can preload. Repeat starts
 * over once everything has played: from the top, or with a new round.
 */
const SHUFFLE_KEY = 'jukebox.shuffle'
const REPEAT_KEY = 'jukebox.repeat'
const shuffle = ref(localStorage.getItem(SHUFFLE_KEY) === '1')
const repeat = ref(localStorage.getItem(REPEAT_KEY) === '1')
watch(shuffle, (on) => localStorage.setItem(SHUFFLE_KEY, on ? '1' : '0'))
watch(repeat, (on) => localStorage.setItem(REPEAT_KEY, on ? '1' : '0'))

/** Played this round, as queued items: the same thing queued twice plays twice */
const shufflePlayed = shallowRef(new Set<Playable>())
/** The order they played in, for Previous */
let shuffleHistory: Playable[] = []
/** The item shuffle plays next, picked ahead */
const plannedNext = shallowRef<Playable | null>(null)
let goingBack = false

function unplayed(): Playable[] {
  const current = currentMedia.value
  return queue.value.filter((item) => item !== current && !shufflePlayed.value.has(item))
}

function planNext() {
  if (!shuffle.value) {
    plannedNext.value = null
    return
  }
  let candidates = unplayed()
  // A new round can begin with anything but what's playing, unless that's all there is
  if (!candidates.length && repeat.value) {
    candidates = queue.value.filter((item) => item !== currentMedia.value)
    if (!candidates.length) candidates = [...queue.value]
  }
  plannedNext.value = candidates.length
    ? candidates[Math.floor(Math.random() * candidates.length)]!
    : null
}

/** Everything played this round: the next item begins a new one */
function startNewRoundIfDone() {
  if (shuffle.value && repeat.value && !unplayed().length) {
    shufflePlayed.value = new Set()
    shuffleHistory = []
  }
}

/** The place in the queue played after the current item, or null at the end */
const upcomingIndex = computed<number | null>(() => {
  const length = queue.value.length
  if (!length) return null
  if (shuffle.value) {
    const planned = plannedNext.value
    const index = planned ? queue.value.indexOf(planned) : -1
    return index === -1 ? null : index
  }
  if (currentIndex.value + 1 < length) return currentIndex.value + 1
  return repeat.value ? 0 : null
})

// Each item that starts counts as played this round; Previous retraces the order
watch(currentMedia, (media) => {
  if (!shuffle.value || !media) return
  if (!shufflePlayed.value.has(media))
    shufflePlayed.value = new Set([...shufflePlayed.value, media])
  if (!goingBack) shuffleHistory.push(media)
  goingBack = false
  planNext()
})
// What was planned or played may have been removed or added to
watch(
  () => queue.value.length,
  () => {
    if (!shuffle.value) return
    const present = new Set(queue.value)
    shufflePlayed.value = new Set([...shufflePlayed.value].filter((item) => present.has(item)))
    shuffleHistory = shuffleHistory.filter((item) => present.has(item))
    if (!plannedNext.value || !present.has(plannedNext.value)) planNext()
  },
)
watch(repeat, () => planNext())

/**
 * Turns shuffle on or off. Turned on partway, what has played so far counts
 * as played this round, so it doesn't come round again.
 */
function setShuffle(on: boolean) {
  shuffle.value = on
  if (on) {
    const playedSoFar = queue.value.slice(0, Math.max(0, currentIndex.value + 1))
    shufflePlayed.value = new Set(playedSoFar)
    shuffleHistory = currentMedia.value ? [currentMedia.value] : []
  } else {
    shufflePlayed.value = new Set()
    shuffleHistory = []
  }
  planNext()
}

/** Queues these and plays them shuffled, from a random one */
function playShuffled(items: Playable[]) {
  if (!items.length) return
  shuffle.value = true
  shufflePlayed.value = new Set()
  shuffleHistory = []
  overwriteQueue(items, Math.floor(Math.random() * items.length))
}

/** Something comes after the current item: the next in order or shuffled, or a repeat */
const canNext = computed(() => currentIndex.value >= 0 && upcomingIndex.value !== null)
/**
 * Previous goes back an item, or restarts the current one when it's a few
 * seconds in; a live station has nothing to restart
 */
const canPrev = computed(() => {
  const media = currentMedia.value
  if (!media) return false
  const earlier = shuffle.value ? shuffleHistory.length > 1 : currentIndex.value > 0
  return earlier || (media.type !== 'radio' && currentTime.value >= 2)
})

function next() {
  const index = upcomingIndex.value
  if (index === null) return
  startNewRoundIfDone()
  playIndex(index)
}

function prev() {
  const elapsed = isExternal(currentMedia.value) ? currentTime.value : audio.currentTime
  if (elapsed >= 2) {
    setSeek(0)
  } else if (shuffle.value && shuffleHistory.length > 1) {
    // Back to what played before this, in the order it played
    shuffleHistory.pop()
    const earlier = shuffleHistory[shuffleHistory.length - 1]!
    const index = queue.value.indexOf(earlier)
    if (index === -1) return
    goingBack = true
    playIndex(index)
  } else if (!shuffle.value && currentIndex.value > 0) {
    playIndex(currentIndex.value - 1)
  } else {
    setSeek(0)
  }
}

function pause() {
  if (isExternal(currentMedia.value) && externalPlayerController) {
    externalPlayerController.pause()
  } else {
    pausedByListener = true
    stopReconnecting()
    finishFade()
    audio.pause()
  }
}

/**
 * Bumped when Play is pressed on a video whose player isn't on the page, as
 * after coming back to Jukebox: the YouTube player loads it, and a local video
 * opens its page
 */
const externalPlayRequests = ref(0)

function togglePlay() {
  if (isExternal(currentMedia.value) && !externalPlayerController) {
    externalPlayRequests.value++
    return
  }
  if (isExternal(currentMedia.value) && externalPlayerController) {
    if (externalPlayerController.paused()) {
      externalPlayerController.play().catch((err) => console.error('Toggle play failed:', err))
    } else {
      externalPlayerController.pause()
    }
  } else {
    if (audio.paused) {
      pausedByListener = false
      // A station that was paused a while is live again, not where it stopped
      if (currentMedia.value?.type === 'radio' && audio.readyState < 2) {
        reconnectTries = 0
        reconnect()
        return
      }
      audio.play().catch((err) => console.error('Toggle play failed:', err))
    } else {
      pause()
    }
  }
}

function registerExternalPlayer(controller: ExternalPlayer) {
  externalPlayerController = controller
  // Update isPlaying state to match the external player's current state
  if (controller && !controller.paused()) {
    isPlaying.value = true
  }
}

function updatePlayingState(playing: boolean) {
  isPlaying.value = playing
}

/** An external player that has no time events reports where it is */
function reportExternalTime(time: number, length: number) {
  currentTime.value = time
  if (length > 0) duration.value = length
}

function unregisterExternalPlayer() {
  externalPlayerController = null
}

function addToQueue(media: Playable | Playable[]) {
  const items = Array.isArray(media) ? media : [media]
  queue.value.push(...items)
}

function addAsNext(media: Playable) {
  if (currentIndex.value >= 0) {
    queue.value.splice(currentIndex.value + 1, 0, media)
  } else {
    queue.value.push(media)
  }
}

function removeFromQueue(media: Playable) {
  const index = queue.value.findIndex((item) => item.id === media.id && item.type === media.type)
  if (index !== -1) {
    queue.value.splice(index, 1)
    if (currentIndex.value >= index) {
      currentIndex.value = Math.max(currentIndex.value - 1, -1)
    }
  }
}

/** Remove the queued item at a place; the same item can be queued twice */
function removeAt(index: number) {
  if (!queue.value[index]) return
  queue.value.splice(index, 1)
  if (currentIndex.value >= index) {
    currentIndex.value = Math.max(currentIndex.value - 1, -1)
  }
}

/** Move a queued item to another place, keeping the playing one playing */
function moveInQueue(from: number, to: number) {
  const items = queue.value
  if (from === to || to < 0 || to >= items.length) return
  const [item] = items.splice(from, 1)
  if (!item) return
  items.splice(to, 0, item)
  const current = currentIndex.value
  if (current === from) currentIndex.value = to
  else if (from < current && to >= current) currentIndex.value = current - 1
  else if (from > current && to <= current) currentIndex.value = current + 1
}

function clearQueue() {
  finishFade()
  releaseStandby()
  stopReconnecting()
  // A video stops too; its player follows the queue for YouTube, and is told for video.js
  if (isExternal(currentMedia.value)) externalPlayerController?.pause()
  queue.value = []
  currentIndex.value = -1
  shufflePlayed.value = new Set()
  shuffleHistory = []
  plannedNext.value = null
  audio.pause()
  audio.src = ''
  isPlaying.value = false
  currentTime.value = 0
  duration.value = 0
}

function overwriteQueue(newQueue: Playable[], startIndex = 0) {
  // A new queue is a new shuffled round
  shufflePlayed.value = new Set()
  shuffleHistory = []
  queue.value.splice(0, queue.value.length, ...newQueue)
  currentIndex.value = startIndex
  if (queue.value[startIndex]) {
    playMedia(queue.value[startIndex])
  }
}

function playFromQueue(media: Playable) {
  const index = queue.value.findIndex((item) => item.id === media.id && item.type === media.type)
  if (index !== -1) {
    playIndex(index)
  }
}

function setSeek(newTime: number) {
  if (isExternal(currentMedia.value) && externalPlayerController) {
    // video.js follows currentTime through VideoView; YouTube's player seeks itself
    currentTime.value = newTime
    externalPlayerController.seek?.(newTime)
  } else {
    // The audio element's seeked event clears it
    seekInProgress = true
    audio.currentTime = newTime
  }

  setTimeout(() => {
    suppressTimeUpdate.value = false
  }, 200) // 2–3 frames at 60fps
}

/** Listen on both elements, but only to the one playing: the other is preloading or fading out */
function onActive(type: string, handler: () => void) {
  for (const el of players) {
    el.addEventListener(type, () => {
      if (el === audio) handler()
    })
  }
}

onActive('play', () => {
  restorePending = false
  // console.log('[audio event] play', { resumePosition: resumePosition.value, currentTime: currentTime.value, awaitingSeekResume: awaitingSeekResume.value, currentMedia: currentMedia.value });
  isPlaying.value = true
  if (awaitingSeekResume.value) return

  trackAction(currentMedia.value!, currentTime.value > 0 ? 'resume' : 'play')
  saveAudiobookProgress(currentMedia.value)
})
onActive('pause', () => {
  restorePending = false
  // console.log('[audio event] pause', { currentMedia: currentMedia.value });
  isPlaying.value = false
  trackAction(currentMedia.value!, 'pause')
  saveAudiobookProgress(currentMedia.value)
})
/**
 * While an episode plays, where it is goes to the server every few seconds,
 * and on to gpodder for phone apps, not only when it's paused or ends
 */
const PROGRESS_INTERVAL_MS = 5_000
window.setInterval(() => {
  const media = currentMedia.value
  if (!isPlaying.value || media?.type !== 'podcast' || awaitingSeekResume.value) return
  if (audio.seeking || currentTime.value <= 0) return
  trackAction(media, 'progress')
}, PROGRESS_INTERVAL_MS)

onActive('ended', () => {
  // A radio stream never ends by itself: it dropped
  if (reconnect()) return
  if (handOff()) return
  if (endedEarly()) return
  // console.log('[audio event] ended', { currentMedia: currentMedia.value });
  finishCurrent()
})

/**
 * A stream that drops can jump straight to its end and end there, though
 * nothing near the end was heard. That isn't finishing the episode: counted as
 * complete, it reached phone apps as played. The player stops where the
 * listening reached instead.
 */
function endedEarly(): boolean {
  if (currentMedia.value?.type !== 'podcast') return false
  const end = audio.duration
  const ranges = audio.played
  if (!Number.isFinite(end) || ranges.length === 0) return false
  // Heard up to the end: at least a couple of seconds of playing ran into it
  for (let i = 0; i < ranges.length; i++) {
    if (ranges.end(i) >= end - 3 && ranges.end(i) - ranges.start(i) >= 2) return false
  }
  let reached = 0
  for (let i = 0; i < ranges.length; i++) {
    if (ranges.end(i) < end - 3) reached = Math.max(reached, ranges.end(i))
  }
  console.warn('Jukebox: the episode jumped to its end; stopping where it was instead')
  isPlaying.value = false
  audio.currentTime = reached
  currentTime.value = reached
  trackAction(currentMedia.value, 'pause')
  return true
}

/**
 * An item that stops partway into its file, such as one audiobook chapter,
 * ends there: the file plays on past it otherwise
 */
function reachedEndAt(): boolean {
  const media = currentMedia.value
  const endAt = media?.endAt
  if (typeof endAt !== 'number' || endAt <= 0 || awaitingSeekResume.value) return false
  if (audio.src !== getStreamUrl(media!) || audio.currentTime < endAt) return false
  audio.pause()
  finishCurrent()
  return true
}

/** The current item is done: count it, then go on to the next one */
function finishCurrent() {
  isPlaying.value = false
  trackAction(currentMedia.value!, 'complete')
  saveAudiobookProgress(currentMedia.value)
  // Asked to stop after this one
  if (sleepUntil.value === 'end') {
    sleepUntil.value = null
    return
  }
  // The whole playlist played through: next time it starts from the top
  const finished = currentMedia.value
  if (
    typeof finished?.playlistId === 'number' &&
    !finished.shared &&
    currentIndex.value + 1 >= queue.value.length
  ) {
    savePlaylistPosition(finished.playlistId, 0)
  }
  next()
}
window.addEventListener('pagehide', () => {
  if (isPlaying.value) saveAudiobookProgress(currentMedia.value, true)
})
onActive('waiting', () => {
  // console.log('[audio event] waiting');
  loading.value = true
  if (currentMedia.value?.type === 'radio' && !pausedByListener) {
    window.clearTimeout(stallTimer)
    stallTimer = window.setTimeout(() => reconnect(), STALL_MS)
  }
})
onActive('playing', () => {
  loading.value = false
  window.clearTimeout(stallTimer)
  if (reconnecting.value) stopReconnecting()
})
onActive('seeking', () => {
  // console.log('[audio event] seeking');
  seekInProgress = true
  loading.value = true
})
onActive('seeked', () => {
  // console.log('[audio event] seeked');
  seekInProgress = false
  loading.value = false
  if (!suppressTimeUpdate.value) {
    currentTime.value = audio.currentTime
  }
  saveAudiobookProgress(currentMedia.value)
})
onActive('timeupdate', () => {
  if (seekInProgress) return
  // console.log('[audio event] timeupdate', { currentTime: audio.currentTime, duration: audio.duration });
  if (!suppressTimeUpdate.value) {
    currentTime.value = audio.currentTime
  }
  if (!duration.value && audio.duration) {
    duration.value = audio.duration || 0
  }
  if (isPlaying.value && Date.now() - lastAudiobookSave >= AUDIOBOOK_SAVE_INTERVAL_MS) {
    saveAudiobookProgress(currentMedia.value)
  }
  if (isPlaying.value && reachedEndAt()) return
  approachEnd()
})
onActive('loadedmetadata', () => {
  // console.log('[audio event] loadedmetadata', { duration: audio.duration });
  if (!duration.value && audio.duration) {
    duration.value = audio.duration
  }
})
onActive('loadstart', () => {
  // console.log('[audio event] loadstart');
  loading.value = true
})

onActive('canplay', () => {
  // console.log('[audio event] canplay', { resumePosition: resumePosition.value, currentTime: currentTime.value, awaitingSeekResume: awaitingSeekResume.value, currentMedia: currentMedia.value });
  loading.value = false

  if (awaitingSeekResume.value && resumePosition.value > 0) {
    audio.currentTime = resumePosition.value
    currentTime.value = resumePosition.value
    awaitingSeekResume.value = false
    resumePosition.value = 0
  }

  if (pausedByListener) return
  audio.play().catch((err) => {
    console.warn('Resume playback after seek failed:', err)
    // The browser wants a click first, as when coming back to Jukebox. A
    // station isn't left downloading meanwhile: Play reconnects it
    if ((err as Error).name === 'NotAllowedError') {
      pausedByListener = true
      if (restorePending) {
        const title = currentMedia.value?.title ?? currentMedia.value?.name
        showInfo(
          typeof title === 'string' && title
            ? t('jukebox', 'Press Play to carry on with {title}', { title }, { escape: false })
            : t('jukebox', 'Press Play to carry on where you left off'),
        )
      }
      // Still meant to be playing: a later visit tries again, until Play or Pause is pressed
      if (currentMedia.value?.type === 'radio') {
        audio.removeAttribute('src')
        audio.load()
      }
    }
  })
})

/**
 * A station nobody saved plays from radio-browser's listing, which can drop it.
 * Retrying that would take minutes to end in "Lost the connection", so the
 * first failure asks whether the station is still there at all.
 */
async function stopIfStationGone(media: Playable) {
  try {
    await axios.get(`/radio/${media.remoteUuid}/now-playing`)
  } catch (err) {
    const status = (err as { response?: { status?: number } }).response?.status
    if (status !== 404 || currentMedia.value !== media) return
    stopReconnecting()
    pausedByListener = true
    loading.value = false
    isPlaying.value = false
    showError(
      t(
        'jukebox',
        '{station} isn’t available any more',
        { station: String(media.name ?? '') },
        { escape: false },
      ),
    )
  }
}

/** The station last asked about, so a run of retries asks only once */
let checkedStation: Playable | null = null

onActive('error', () => {
  // console.log('[audio event] error');
  const media = currentMedia.value
  if (media?.type === 'radio' && checkedStation !== media) {
    checkedStation = media
    void stopIfStationGone(media)
  }
  if (reconnect()) return
  loading.value = false
})

watch(currentMedia, (_newMedia, oldMedia) => {
  if (oldMedia && oldMedia.type === 'podcast') {
    trackAction(oldMedia, 'pause')
  }
})

/*
 * Speed: podcasts and audiobooks play at the listener's chosen speed (kept
 * between visits); songs always play as recorded.
 */
const SPEED_KEY = 'jukebox.speed'
const SPEEDS = [0.75, 1, 1.25, 1.5, 1.75, 2]
const storedSpeed = Number(localStorage.getItem(SPEED_KEY) ?? '1')
const speed = ref(SPEEDS.includes(storedSpeed) ? storedSpeed : 1)
const isSpoken = (media: Playable | null | undefined) =>
  media?.type === 'podcast' || media?.type === 'audiobook'

function applySpeed() {
  const rate = isSpoken(currentMedia.value) ? speed.value : 1
  for (const el of players) {
    el.defaultPlaybackRate = rate
    el.playbackRate = rate
  }
}
function setSpeed(value: number) {
  speed.value = value
  localStorage.setItem(SPEED_KEY, String(value))
  applySpeed()
}
watch(currentMedia, applySpeed)
// A newly loaded file starts at the default rate, so it's set again once it can play
onActive('loadedmetadata', applySpeed)

/** Jump within what's playing, e.g. back 15 seconds or ahead 30 */
function seekBy(seconds: number) {
  const media = currentMedia.value
  if (!media || media.type === 'radio') return
  // A video plays in its own player, which follows the shared position
  if (isExternal(media)) {
    setSeek(Math.max(0, currentTime.value + seconds))
    return
  }
  const target = Math.max(0, audio.currentTime + seconds)
  setSeek(Number.isFinite(audio.duration) ? Math.min(target, audio.duration - 0.5) : target)
}

/*
 * Sleep timer: playback fades out and pauses after a while, or when the
 * current item ends.
 */
const sleepUntil = ref<number | 'end' | null>(null)
let sleepTimer: number | undefined
function fallAsleep() {
  sleepUntil.value = null
  window.clearTimeout(sleepTimer)
  // A few seconds' fade, so it doesn't stop with a jolt
  const start = audio.volume
  const steps = 20
  let step = 0
  const fadeTimer = window.setInterval(() => {
    step++
    audio.volume = Math.max(0, start * (1 - step / steps))
    if (step >= steps) {
      window.clearInterval(fadeTimer)
      pause()
      setLevel(audio, levels.get(audio) ?? 1)
    }
  }, 150)
}
/** Minutes until playback stops, 'end' to stop after the current item, or null to turn it off */
function setSleepTimer(choice: number | 'end' | null) {
  window.clearTimeout(sleepTimer)
  if (choice === null || choice === 'end') {
    sleepUntil.value = choice
    return
  }
  sleepUntil.value = Date.now() + choice * 60_000
  sleepTimer = window.setTimeout(fallAsleep, choice * 60_000)
}

/** A playlist remembers the item playing, so it can carry on from there next time */
function savePlaylistPosition(playlistId: number, index: number) {
  axios
    .put(`/playlists/${playlistId}`, { lastIndex: index })
    .catch((err) => console.warn('Saving the playlist position failed:', err))
}
watch(currentMedia, (media) => {
  if (
    typeof media?.playlistId === 'number' &&
    typeof media.playlistIndex === 'number' &&
    !media.shared
  ) {
    savePlaylistPosition(media.playlistId, media.playlistIndex)
  }
})

/*
 * The queue, the item playing and where in it, kept in this browser so leaving
 * Jukebox for another app, reloading or closing the tab doesn't lose them.
 */
const SESSION_KEY = 'jukebox.session'
const SESSION_SAVE_MS = 5_000
/** Too long to be worth keeping, and shown again once the item's page loads */
const BULKY = ['description', 'rawData', 'raw_data', 'lyrics', 'show_notes', 'chapters']
const MAX_SAVED_ITEMS = 1000

interface SavedSession {
  queue: Playable[]
  index: number
  time: number
  playing: boolean
}

let lastSessionSave = 0
/** Set as the page goes away: the pause the browser may send then isn't the listener's */
let leaving = false
/** Restored something that was playing, and it hasn't started or been paused yet */
let restorePending = false
function saveSession() {
  if (leaving) return
  lastSessionSave = Date.now()
  try {
    if (!queue.value.length) {
      localStorage.removeItem(SESSION_KEY)
      return
    }
    // A huge queue keeps the stretch around what's playing
    let start = 0
    if (queue.value.length > MAX_SAVED_ITEMS) {
      start = Math.max(
        0,
        Math.min(currentIndex.value - MAX_SAVED_ITEMS / 2, queue.value.length - MAX_SAVED_ITEMS),
      )
    }
    const items = queue.value.slice(start, start + MAX_SAVED_ITEMS).map((item) => {
      const slim: Playable = { ...item }
      for (const key of BULKY) delete slim[key]
      return slim
    })
    const session: SavedSession = {
      queue: items,
      index: currentIndex.value - start,
      time: Math.floor(currentTime.value),
      playing: isPlaying.value || restorePending,
    }
    localStorage.setItem(SESSION_KEY, JSON.stringify(session))
  } catch (err) {
    console.warn('Couldn’t save the queue:', err)
  }
}

function readSession(): SavedSession | null {
  try {
    const parsed = JSON.parse(localStorage.getItem(SESSION_KEY) ?? 'null') as SavedSession | null
    if (!parsed || !Array.isArray(parsed.queue) || !parsed.queue.length) return null
    return parsed
  } catch {
    return null
  }
}

/** Puts back what was playing, at the same place; plays again if it was playing and the browser lets it */
async function restoreSession() {
  const saved = readSession()
  if (!saved) return
  queue.value = saved.queue
  currentIndex.value = Math.min(Math.max(0, saved.index), saved.queue.length - 1)
  const media = currentMedia.value
  if (!media) return
  const time = Math.max(0, saved.time || 0)
  duration.value = typeof media.duration === 'number' ? media.duration : 0
  currentTime.value = media.type === 'radio' ? 0 : time

  // Their own player picks the place up when Play is pressed
  if (isExternal(media)) {
    if (media.type === 'youtube') media.position = time
    return
  }
  pausedByListener = !saved.playing
  restorePending = saved.playing
  // A paused station isn't worth downloading; Play reconnects it
  if (media.type === 'radio' && !saved.playing) return

  // A podcast's position is kept on the server too, which knows about other devices
  let start = media.type === 'radio' ? 0 : time
  if (media.type === 'podcast') {
    try {
      const response = await axios.get(`/podcasts/episodes/${media.id}/position`)
      start = response.data.position || time
    } catch {
      // The local copy will do
    }
  }
  if (currentMedia.value !== media) return
  resumePosition.value = start
  awaitingSeekResume.value = start > 0
  currentTime.value = start
  setLevel(audio, gainFor(media))
  audio.src = getStreamUrl(media)
  audio.load()
}

watch([() => queue.value.length, currentIndex, isPlaying], saveSession)
watch(currentTime, () => {
  if (Date.now() - lastSessionSave >= SESSION_SAVE_MS) saveSession()
})
window.addEventListener('pagehide', () => {
  saveSession()
  leaving = true
})
// Back from the browser's back/forward cache: the page is live again
window.addEventListener('pageshow', () => (leaving = false))
document.addEventListener('visibilitychange', () => {
  if (document.visibilityState === 'hidden') saveSession()
})
void restoreSession()

function usePlayback() {
  return {
    get audio() {
      return audio
    },
    volume,
    muted,
    reconnecting,
    speed,
    speeds: SPEEDS,
    setSpeed,
    seekBy,
    sleepUntil,
    setSleepTimer,
    setVolume,
    toggleMute,
    isPlaying,
    currentMedia,
    queue,
    loading,
    currentIndex,
    currentTime,
    duration,
    playMedia,
    addToQueue,
    addAsNext,
    removeFromQueue,
    removeAt,
    moveInQueue,
    playFromQueue,
    overwriteQueue,
    clearQueue,
    playIndex,
    next,
    prev,
    canNext,
    canPrev,
    togglePlay,
    pause,
    setSeek,
    trackAction,
    registerExternalPlayer,
    unregisterExternalPlayer,
    updatePlayingState,
    reportExternalTime,
    externalPlayRequests,
    /** The skip buttons' jumps for what's playing, or null when it has none */
    skips: computed<Skips | null>(() => {
      const type = currentMedia.value?.type
      return type === 'podcast' || type === 'audiobook' ? skips[type] : null
    }),
    shuffle,
    repeat,
    setShuffle,
    playShuffled,
    toggleRepeat: () => (repeat.value = !repeat.value),
    /** Read the playback settings again, after they've been changed */
    reloadPlaybackSettings: () => loadPlaybackSettings(true),
  }
}

export const playback = usePlayback()
export default playback
