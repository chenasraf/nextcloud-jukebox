import { ref, computed } from 'vue'
import type Player from 'video.js/dist/types/player'
import type { Video } from '@/models/media'
import videojs from 'video.js'
import { axios } from '@/axios'

const player = ref<Player | null>(null)
const currentVideo = ref<Video | null>(null)
const videoElement = ref<HTMLVideoElement | null>(null)
const isInitialized = ref(false)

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

    player.value = videojs(element, {
      controls: true,
      responsive: true,
      aspectRatio: '16:9',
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
    // The ref unwraps Player's type; it's the same object
    addSubtitles(player.value as Player, video)

    return player.value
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
    initializePlayer,
    disposePlayer,
    movePlayerToElement,
  }
}

export default useVideoPlayer
