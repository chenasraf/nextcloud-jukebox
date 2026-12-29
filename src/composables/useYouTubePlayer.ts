import { computed, ref, watch } from 'vue'
import { t } from '@nextcloud/l10n'
import { axios } from '@/axios'
import playback, { type Playable } from '@/composables/usePlayback'

/** The parts of YouTube's IFrame Player API Jukebox uses */
interface YTPlayer {
  playVideo(): void
  pauseVideo(): void
  seekTo(seconds: number, allowSeekAhead: boolean): void
  getCurrentTime(): number
  getDuration(): number
  getPlayerState(): number
  loadVideoById(options: { videoId: string; startSeconds?: number }): void
  setVolume(volume: number): void
  mute(): void
  unMute(): void
  destroy(): void
}

interface YTNamespace {
  Player: new (
    element: HTMLElement,
    options: {
      host?: string
      videoId: string
      width?: string | number
      height?: string | number
      playerVars?: Record<string, string | number>
      events?: {
        onReady?: (event: { target: YTPlayer }) => void
        onStateChange?: (event: { data: number; target: YTPlayer }) => void
        onError?: (event: { data: number }) => void
      }
    },
  ) => YTPlayer
}

declare global {
  interface Window {
    YT?: YTNamespace
    onYouTubeIframeAPIReady?: () => void
  }
}

const ENDED = 0
const PLAYING = 1
const PAUSED = 2

let apiPromise: Promise<YTNamespace> | null = null

/** Loads YouTube's player script once, on the first YouTube video played */
function loadApi(): Promise<YTNamespace> {
  if (window.YT?.Player) return Promise.resolve(window.YT)
  apiPromise ??= new Promise((resolve, reject) => {
    const previous = window.onYouTubeIframeAPIReady
    window.onYouTubeIframeAPIReady = () => {
      previous?.()
      if (window.YT) resolve(window.YT)
    }
    const script = document.createElement('script')
    script.src = 'https://www.youtube.com/iframe_api'
    script.async = true
    script.onerror = () => {
      apiPromise = null
      reject(new Error(t('jukebox', 'Couldn’t load YouTube’s player')))
    }
    document.head.appendChild(script)
  })
  return apiPromise
}

/** The YouTube video playing, as the queue holds it */
const current = ref<Playable | null>(null)
const isPaused = ref(true)
const isFullscreen = ref(false)
const error = ref<string | null>(null)
/**
 * Where the player shows on the page: the watch page's video area. With none,
 * the player floats in a corner, so it never moves to another parent, which
 * would reload YouTube's frame and restart the video.
 */
const anchor = ref<HTMLElement | null>(null)
/** Closed from the corner player: hidden until another YouTube video plays */
const dismissed = ref(false)

let player: YTPlayer | null = null
let creating: Promise<YTPlayer> | null = null
/** The element YouTube's frame replaces; YouTubeHost provides it */
let mount: HTMLElement | null = null
/** The element that goes fullscreen: the frame's wrapper */
let frameBox: HTMLElement | null = null
let ticker: number | undefined

const PROGRESS_SAVE_MS = 15_000
let lastSaved = 0

function progressUrl(media: Playable) {
  return `${axios.defaults.baseURL}/youtube/${media.id}/progress`
}

/** Remembers where the viewer is: every 15 seconds while it plays, on pause, at the end and when the page closes */
function saveProgress(keepalive = false) {
  const media = current.value
  // Someone else's video, from a shared playlist, keeps no progress
  if (!player || !media || media.shared) return
  const position = Math.floor(player.getCurrentTime() || 0)
  const duration = Math.round(player.getDuration() || 0) || undefined
  lastSaved = Date.now()
  media.position = position
  if (duration) media.duration = duration
  const body = { position, duration }
  if (keepalive) {
    // axios can't outlive the page; fetch can
    fetch(progressUrl(media), {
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
  axios
    .put(progressUrl(media), body)
    .catch((err) => console.warn('Saving the YouTube position failed:', err))
}

window.addEventListener('pagehide', () => {
  if (player && !isPaused.value) saveProgress(true)
})

/** YouTube's player has no time events, so the player bar's position is read a few times a second */
function tick() {
  if (!player) return
  playback.reportExternalTime(player.getCurrentTime() || 0, player.getDuration() || 0)
  if (!isPaused.value && Date.now() - lastSaved >= PROGRESS_SAVE_MS) saveProgress()
}

function onStateChange(state: number) {
  if (state === PLAYING) {
    isPaused.value = false
    error.value = null
    playback.updatePlayingState(true)
    window.clearInterval(ticker)
    ticker = window.setInterval(tick, 250)
    tick()
  } else if (state === PAUSED || state === ENDED) {
    isPaused.value = true
    playback.updatePlayingState(false)
    window.clearInterval(ticker)
    tick()
    saveProgress()
    if (state === ENDED) playback.next()
  }
}

const ERRORS: Record<number, string> = {
  2: t('jukebox', 'This isn’t a valid YouTube video'),
  5: t('jukebox', 'YouTube’s player can’t play this video here'),
  100: t('jukebox', 'This video is private or no longer on YouTube'),
  101: t('jukebox', 'This video can’t be played outside YouTube'),
  150: t('jukebox', 'This video can’t be played outside YouTube'),
}

function applyVolume() {
  if (!player) return
  player.setVolume(Math.round(playback.volume.value * 100))
  if (playback.muted.value) player.mute()
  else player.unMute()
}
watch([playback.volume, playback.muted], applyVolume)

function startAt(media: Playable) {
  return typeof media.position === 'number' && media.position > 0 ? media.position : 0
}

async function create(media: Playable): Promise<YTPlayer> {
  const YT = await loadApi()
  if (!mount) throw new Error('The YouTube player has nowhere to show')
  return new Promise((resolve) => {
    const created = new YT.Player(mount!, {
      host: 'https://www.youtube-nocookie.com',
      videoId: String(media.videoId),
      width: '100%',
      height: '100%',
      playerVars: {
        autoplay: 1,
        playsinline: 1,
        rel: 0,
        start: startAt(media),
        origin: window.location.origin,
      },
      events: {
        onReady: () => {
          player = created
          applyVolume()
          resolve(created)
        },
        onStateChange: (event) => onStateChange(event.data),
        onError: (event) => {
          error.value = ERRORS[event.data] ?? t('jukebox', 'YouTube couldn’t play this video')
          isPaused.value = true
          playback.updatePlayingState(false)
        },
      },
    })
  })
}

/** Plays a YouTube video from the queue, where the viewer left it */
async function load(media: Playable) {
  if (current.value && player && current.value.id !== media.id) saveProgress()
  current.value = media
  dismissed.value = false
  error.value = null
  playback.registerExternalPlayer({
    play: async () => player?.playVideo(),
    pause: () => player?.pauseVideo(),
    paused: () => isPaused.value,
    seek: (seconds: number) => player?.seekTo(seconds, true),
  })
  if (player) {
    player.loadVideoById({ videoId: String(media.videoId), startSeconds: startAt(media) })
    return
  }
  creating ??= create(media).finally(() => (creating = null))
  try {
    await creating
  } catch (err) {
    error.value = (err as Error).message
  }
  // Another video may have been picked while the player was being made
  if (player && current.value && current.value.id !== media.id) load(current.value)
}

/** Plays a YouTube video now, even the one already loaded after its player was closed */
function play(media: Playable) {
  const already = playback.currentMedia.value
  playback.playMedia(media)
  if (already?.type === 'youtube' && already.id === media.id) {
    if (dismissed.value || !player) load(already)
    else player.playVideo()
  }
}

function stop() {
  if (player && !isPaused.value) player.pauseVideo()
}

/** Hides the corner player and stops the video */
function dismiss() {
  stop()
  dismissed.value = true
}

function toggleFullscreen() {
  if (!frameBox) return
  if (document.fullscreenElement) document.exitFullscreen().catch(() => {})
  else frameBox.requestFullscreen().catch((err) => console.warn('Couldn’t go fullscreen:', err))
}
document.addEventListener('fullscreenchange', () => {
  isFullscreen.value = !!frameBox && document.fullscreenElement === frameBox
})

// The queue decides what plays: moving to a YouTube video loads it, and moving
// away from one pauses it
watch(playback.currentMedia, (media) => {
  if (media?.type === 'youtube') {
    if (media.id !== current.value?.id || !player || dismissed.value) load(media)
  } else if (current.value) {
    stop()
  }
})

// Play pressed on a YouTube video put back from an earlier visit: its player loads now
watch(playback.externalPlayRequests, () => {
  const media = playback.currentMedia.value
  if (media?.type === 'youtube') load(media)
})

export function useYouTubePlayer() {
  return {
    current: computed(() => current.value),
    isPaused: computed(() => isPaused.value),
    isFullscreen: computed(() => isFullscreen.value),
    error: computed(() => error.value),
    dismissed: computed(() => dismissed.value),
    anchor,
    /** YouTubeHost hands over the element YouTube's frame goes in, and the box around it */
    setMount(element: HTMLElement | null, box: HTMLElement | null) {
      mount = element
      frameBox = box
    },
    play,
    dismiss,
    toggleFullscreen,
  }
}

export default useYouTubePlayer
