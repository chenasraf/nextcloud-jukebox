import { ref, computed } from 'vue'
import type Player from 'video.js/dist/types/player'
import type { Video } from '@/models/media'
import videojs from 'video.js'
import { axios } from '@/axios'

const player = ref<Player | null>(null)
const currentVideo = ref<Video | null>(null)
const videoElement = ref<HTMLVideoElement | null>(null)
const isInitialized = ref(false)
/** Paused, or not started: the page and the mini player show a play button then */
const isPaused = ref(true)
const isFullscreen = ref(false)
/** The video's own width and height, once known */
const naturalSize = ref<{ width: number; height: number } | null>(null)

/**
 * Subtitle files next to the video become tracks in the player's subtitles menu,
 * all off until the viewer picks one
 */
async function addSubtitles(target: Player, video: Video) {
  try {
    const res = await axios.get(`/video/${video.id}/subtitles`)
    const tracks: { label: string; language: string | null; url: string }[] =
      res.data.subtitles ?? []
    // The viewer may have moved on to another video meanwhile
    if ((player.value as Player | null) !== target || !tracks.length) return

    // Loading the source can clear tracks added before it, so they're put back
    // whenever it loads, each once
    const ensureTracks = () => {
      const list = target.textTracks() as unknown as ArrayLike<TextTrack>
      const present = new Set(Array.from({ length: list.length }, (_, i) => list[i]?.label))
      for (const track of tracks) {
        if (present.has(track.label)) continue
        target.addRemoteTextTrack(
          {
            kind: 'subtitles',
            src: track.url,
            srclang: track.language ?? undefined,
            label: track.label,
          },
          true,
        )
      }
    }
    target.on('loadedmetadata', ensureTracks)
    if (target.readyState() >= 1) ensureTracks()
  } catch (err) {
    console.warn('Couldn’t load subtitles:', err)
  }
}

const PROGRESS_SAVE_MS = 15_000

/**
 * Picks the video up where the viewer left it, and remembers where they are:
 * every 15 seconds while it plays, on pause, at the end, and when the page closes
 */
function trackProgress(target: Player, video: Video) {
  const url = `${axios.defaults.baseURL}/video/${video.id}/progress`
  let lastSaved = 0
  const save = (keepalive = false) => {
    if ((player.value as Player | null) !== target) return
    const position = Math.floor(target.currentTime() ?? 0)
    lastSaved = Date.now()
    if (keepalive) {
      // axios can't outlive the page; fetch can
      fetch(url, {
        method: 'PUT',
        keepalive: true,
        headers: {
          'Content-Type': 'application/json',
          'OCS-APIRequest': 'true',
          requesttoken: document.head.dataset.requesttoken ?? '',
        },
        body: JSON.stringify({ position }),
      }).catch(() => {})
      return
    }
    axios
      .put(url, { position })
      .catch((err) => console.warn('Saving the video position failed:', err))
  }

  const resumeAt = video.position ?? 0
  if (resumeAt > 0) {
    target.one('loadedmetadata', () => target.currentTime(resumeAt))
  }
  target.on('timeupdate', () => {
    if (!target.paused() && Date.now() - lastSaved >= PROGRESS_SAVE_MS) save()
  })
  target.on('pause', () => save())
  target.on('ended', () => save())
  const onPageHide = () => {
    if (!target.paused()) save(true)
  }
  window.addEventListener('pagehide', onPageHide)
  target.on('dispose', () => window.removeEventListener('pagehide', onPageHide))
}

export function useVideoPlayer() {
  const initializePlayer = (
    element: HTMLVideoElement,
    video: Video,
    streamUrl: string,
    mimeType: string,
  ) => {
    // Dispose existing player if any
    if (player.value) {
      player.value.dispose()
      player.value = null
    }

    videoElement.value = element
    currentVideo.value = video
    isInitialized.value = true

    isPaused.value = true
    isFullscreen.value = false
    naturalSize.value =
      video.width && video.height ? { width: video.width, height: video.height } : null

    // The player bar is the controls; video.js shows its own only in fullscreen,
    // where the bar can't be seen. The page sizes the player, so it just fills it
    player.value = videojs(element, {
      controls: false,
      fill: true,
      bigPlayButton: false,
      preload: 'auto',
      html5: {
        vhs: {
          overrideNative: true,
        },
        nativeAudioTracks: false,
        nativeVideoTracks: false,
        // The browser's own subtitle tracks live on the <video> element, so the
        // page's re-renders don't drop them as they did video.js's emulated ones
        nativeTextTracks: true,
      },
    })

    player.value.src({
      src: streamUrl,
      type: mimeType,
    })
    const created = player.value as Player
    created.on('play', () => (isPaused.value = false))
    created.on('pause', () => (isPaused.value = true))
    created.on('ended', () => (isPaused.value = true))
    created.on('fullscreenchange', () => {
      isFullscreen.value = created.isFullscreen() ?? false
      created.controls(isFullscreen.value)
    })
    created.on('loadedmetadata', () => {
      const media = created.el().querySelector('video')
      if (media && media.videoWidth && media.videoHeight) {
        naturalSize.value = { width: media.videoWidth, height: media.videoHeight }
      }
    })
    // The ref unwraps Player's type; it's the same object
    addSubtitles(player.value as Player, video)
    trackProgress(player.value as Player, video)

    return player.value
  }

  const togglePlay = () => {
    const target = player.value
    if (!target) return
    if (target.paused())
      target.play()?.catch((err) => console.warn('Couldn’t play the video:', err))
    else target.pause()
  }

  const toggleFullscreen = () => {
    const target = player.value
    if (!target) return
    if (target.isFullscreen()) target.exitFullscreen()
    else target.requestFullscreen()
  }

  const disposePlayer = () => {
    if (player.value) {
      player.value.dispose()
      player.value = null
    }
    videoElement.value = null
    currentVideo.value = null
    isInitialized.value = false
  }

  const movePlayerToElement = (element: HTMLVideoElement) => {
    if (!player.value) return

    // Get the underlying native video element from video.js
    const nativeVideoElement = player.value.el().querySelector('video')
    if (nativeVideoElement) {
      // Detach from current parent and attach to new parent
      element.parentNode?.replaceChild(nativeVideoElement, element)
      videoElement.value = element
    }
  }

  return {
    player: computed(() => player.value),
    currentVideo: computed(() => currentVideo.value),
    videoElement: computed(() => videoElement.value),
    isInitialized: computed(() => isInitialized.value),
    isPaused: computed(() => isPaused.value),
    isFullscreen: computed(() => isFullscreen.value),
    naturalSize: computed(() => naturalSize.value),
    togglePlay,
    toggleFullscreen,
    initializePlayer,
    disposePlayer,
    movePlayerToElement,
  }
}

export default useVideoPlayer
