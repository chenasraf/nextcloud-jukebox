<template>
  <Page
    :loading="isLoading"
    :error="loadFailed ? errorMessage : ''"
    :not-found="notFound"
    back-to="/videos"
    :back-label="backLabel"
    @retry="load">
    <template #title>
      {{ video?.title || 'Video' }}
    </template>

    <div v-if="video" class="video-container">
      <NcNoteCard v-if="showError" type="error">
        <h3>Video format not supported in {{ browserName }}</h3>
        <p>
          This {{ videoFileExtension.toUpperCase() }} file contains codecs that
          {{ browserName }} cannot play.
          <span v-if="isFirefox">Chrome may have better compatibility with this file format.</span>
        </p>
        <p>You can download the video to play it in a media player like VLC or MPV.</p>
        <div class="error-actions">
          <NcButton
            :href="streamUrl"
            :download="video.path.split('/').pop()"
            variant="primary"
            size="large">
            Download Video
          </NcButton>
          <NcButton
            v-if="isFirefox"
            :href="currentUrl"
            target="_blank"
            variant="secondary"
            size="large">
            Try in Chrome
          </NcButton>
        </div>
      </NcNoteCard>

      <template v-else>
        <NcNoteCard v-if="videoFileExtension === 'mkv'" type="warning">
          <p>
            <strong>Note:</strong> MKV files may have audio compatibility issues in web browsers. If
            you don't hear sound, the file likely uses an unsupported audio codec (e.g., AC3, DTS).
            Try downloading the video to play in VLC or MPV for full audio support.
          </p>
        </NcNoteCard>

        <!-- The space left for the video; the video takes as much of it as its shape allows -->
        <div ref="stageElement" class="video-stage">
          <div
            class="video-wrapper"
            :style="fitStyle"
            @click="onVideoClick"
            @dblclick="onVideoDoubleClick">
            <video
              ref="videoElement"
              class="video-js"
              :poster="video.thumbnail ?? undefined"></video>
            <VideoPlayOverlay />
          </div>
        </div>
      </template>
    </div>
  </Page>
</template>

<script lang="ts">
  import { defineComponent, ref, onMounted, computed, watch, onUnmounted, nextTick } from 'vue'
  import { useRoute } from 'vue-router'
  import { t } from '@nextcloud/l10n'
  import { axios } from '@/axios'
  import Page from '@/components/Page.vue'
  import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import playback from '@/composables/usePlayback'
  import { useVideoPlayer } from '@/composables/useVideoPlayer'
  import VideoPlayOverlay from '@/components/media/VideoPlayOverlay.vue'
  import type { Video } from '@/models/media'
  import type Player from 'video.js/dist/types/player'
  import 'video.js/dist/video-js.css'

  export default defineComponent({
    name: 'VideoView',
    components: {
      Page,
      NcNoteCard,
      NcButton,
      VideoPlayOverlay,
    },
    setup() {
      const route = useRoute()
      const video = ref<Video | null>(null)
      const isLoading = ref(true)
      const videoElement = ref<HTMLVideoElement | null>(null)
      const showError = ref(false)
      const { overwriteQueue, isPlaying, currentTime, setSeek, currentMedia, updatePlayingState } =
        playback
      const {
        player,
        initializePlayer,
        isInitialized,
        isFullscreen,
        naturalSize,
        togglePlay,
        toggleFullscreen,
      } = useVideoPlayer()

      // Fits the video inside the space it has, keeping its own shape
      const stageElement = ref<HTMLElement | null>(null)
      const stageSize = ref({ width: 0, height: 0 })
      const stageObserver = new ResizeObserver(([entry]) => {
        if (entry)
          stageSize.value = { width: entry.contentRect.width, height: entry.contentRect.height }
      })
      watch(stageElement, (element, previous) => {
        if (previous) stageObserver.unobserve(previous)
        if (element) stageObserver.observe(element)
      })
      onUnmounted(() => stageObserver.disconnect())
      const fitStyle = computed(() => {
        const { width, height } = stageSize.value
        if (!width || !height) return {}
        const size = naturalSize.value
        const ratio = size ? size.width / size.height : 16 / 9
        const fitWidth = Math.min(width, height * ratio)
        return { width: `${Math.floor(fitWidth)}px`, height: `${Math.floor(fitWidth / ratio)}px` }
      })

      // One click plays or pauses, two go fullscreen; in fullscreen video.js handles both
      let clickTimer: number | undefined
      const onVideoClick = () => {
        if (isFullscreen.value) return
        window.clearTimeout(clickTimer)
        clickTimer = window.setTimeout(togglePlay, 220)
      }
      const onVideoDoubleClick = () => {
        if (isFullscreen.value) return
        window.clearTimeout(clickTimer)
        toggleFullscreen()
      }

      const streamUrl = computed(() => {
        if (!video.value) return ''
        return `${axios.defaults.baseURL}/video/${video.value.id}/stream`
      })

      const videoMimeType = computed(() => {
        if (!video.value?.path) return 'video/mp4'
        const ext = video.value.path.split('.').pop()?.toLowerCase()
        const mimeTypes: Record<string, string> = {
          mp4: 'video/mp4',
          webm: 'video/webm',
          ogg: 'video/ogg',
          ogv: 'video/ogg',
          mkv: 'video/webm', // Try webm MIME type as webm is a subset of MKV
          avi: 'video/x-msvideo',
          mov: 'video/quicktime',
        }
        return mimeTypes[ext || ''] || 'video/mp4'
      })

      const videoFileExtension = computed(() => {
        if (!video.value?.path) return ''
        return video.value.path.split('.').pop()?.toLowerCase() || ''
      })

      const isFirefox = /Firefox/i.test(navigator.userAgent)
      const browserName = computed(() => {
        const ua = navigator.userAgent
        if (/Firefox/i.test(ua)) return 'Firefox'
        if (/Chrome/i.test(ua)) return 'Chrome'
        if (/Safari/i.test(ua)) return 'Safari'
        if (/Edge/i.test(ua)) return 'Edge'
        return 'your browser'
      })

      const currentUrl = computed(() => window.location.href)

      let isSyncing = false

      const loadFailed = ref(false)
      const notFound = ref(false)

      // Also sets up the player, so it stays a plain function rather than a useLoader
      const load = async () => {
        const id = decodeURIComponent(route.params.id as string)
        isLoading.value = true
        loadFailed.value = false
        notFound.value = false

        try {
          const res = await axios.get(`/video/${id}`)
          video.value = res.data
          isLoading.value = false

          // Add video to queue
          if (video.value) {
            // Opening the page of the video already in the queue keeps the queue
            const current = currentMedia.value
            if (current?.type !== 'video' || current.id !== video.value.id) {
              overwriteQueue([{ type: 'video', ...video.value }], 0)
            }

            // Wait for DOM to update before initializing video.js
            await nextTick()

            // Initialize or reattach video.js player
            if (videoElement.value) {
              console.log('Initializing video.js player')

              const wasInitialized = isInitialized.value

              // If player already exists and is playing the same video, move it to this element
              if (wasInitialized && player.value) {
                console.log('Reattaching existing player')

                // Save the playing state before moving
                const wasPlaying = !player.value.paused()
                const savedTime = player.value.currentTime()

                const playerEl = player.value.el()
                if (videoElement.value.parentNode && playerEl) {
                  videoElement.value.parentNode.replaceChild(playerEl, videoElement.value)
                  videoElement.value = playerEl.querySelector('video')

                  // Restore playing state after move - always call play if it was playing
                  if (wasPlaying) {
                    await nextTick()
                    setTimeout(() => {
                      if (player.value) {
                        player.value.currentTime(savedTime)
                        player.value
                          .play()
                          ?.catch((err) =>
                            console.warn('Failed to resume play after reattach:', err),
                          )
                      }
                    }, 50)
                  }
                }
              } else {
                // Initialize new player
                const newPlayer = initializePlayer(
                  videoElement.value,
                  video.value,
                  streamUrl.value,
                  videoMimeType.value,
                )

                console.log('Video.js player initialized:', newPlayer)
                console.log('Video source set:', streamUrl.value, videoMimeType.value)
              }

              // Register video player with playback composable for MediaControls integration
              if (player.value) {
                playback.registerExternalPlayer({
                  play: () => player.value!.play() || Promise.resolve(),
                  pause: () => player.value!.pause(),
                  paused: () => player.value!.paused(),
                })

                // Update playing state when reattaching
                if (wasInitialized) {
                  updatePlayingState(!player.value.paused())
                }
              }

              // Event listeners - only add if this is a newly initialized player
              if (!wasInitialized && player.value) {
                player.value.on('play', () => {
                  console.log('Video play event')
                  updatePlayingState(true)
                })

                player.value.on('pause', () => {
                  console.log('Video pause event')
                  updatePlayingState(false)
                })

                player.value.on('ended', () => {
                  console.log('Video ended event')
                  playback.next()
                })

                player.value.on('timeupdate', () => {
                  if (!isSyncing && player.value) {
                    const time = player.value.currentTime()
                    if (time !== undefined && Math.abs(currentTime.value - time) > 0.5) {
                      setSeek(time)
                    }
                  }
                })

                player.value.on('error', () => {
                  const error = player.value?.error()
                  console.error('Video.js error:', error)

                  // Check for unsupported media errors
                  if (error && (error.code === 4 || error.code === 3)) {
                    // MEDIA_ERR_SRC_NOT_SUPPORTED (4) or MEDIA_ERR_DECODE (3)
                    console.log('Media format not supported, showing error message')
                    showError.value = true
                  }
                })

                player.value.on('loadedmetadata', () => {
                  console.log('Video metadata loaded')
                })
              }

              // Auto-play
              if (player.value) {
                const p = player.value
                p.ready(() => {
                  console.log('Video.js ready, attempting auto-play')
                  p.play()
                    ?.then(() => {
                      // Ensure playing state is updated after play starts
                      updatePlayingState(true)
                    })
                    .catch((err) => console.error('Auto-play failed:', err))
                })
              }
            } else {
              console.error('Video element not found')
            }
          }
        } catch (err) {
          if ((err as { response?: { status?: number } }).response?.status === 404) {
            notFound.value = true
          } else {
            loadFailed.value = true
            console.error('Failed to load video:', err)
          }
          isLoading.value = false
        }
      }
      onMounted(load)

      // Sync video currentTime when seeking from external controls
      let lastExternalSeek = 0
      watch(
        currentTime,
        (time) => {
          if (!player.value || isSyncing) return
          const currentPlayerTime = player.value.currentTime()
          if (currentPlayerTime === undefined) return
          const diff = Math.abs(currentPlayerTime - time)
          // Only sync if difference is significant (more than 1 second) to avoid feedback loops
          if (diff > 1 && Date.now() - lastExternalSeek > 500) {
            player.value.currentTime(time)
            lastExternalSeek = Date.now()
          }
        },
        { flush: 'post' },
      )

      // When current media changes away from this video, pause it
      watch(
        currentMedia,
        (media) => {
          if (!player.value) return
          if (!media || media.type !== 'video' || media.id !== video.value?.id) {
            player.value.pause()
          }
        },
        { flush: 'post' },
      )

      onUnmounted(() => {
        // Don't unregister or dispose the player when unmounting - it will be moved to the mini player
        // The player registration and disposal will be handled by the mini player
        console.log('VideoView unmounting, player will persist in mini player')
      })

      return {
        video,
        isLoading,
        loadFailed,
        notFound,
        load,
        errorMessage: t('jukebox', 'Couldn’t load this video'),
        backLabel: t('jukebox', 'Back to videos'),
        streamUrl,
        videoMimeType,
        videoFileExtension,
        videoElement,
        showError,
        isFirefox,
        browserName,
        currentUrl,
        stageElement,
        fitStyle,
        onVideoClick,
        onVideoDoubleClick,
      }
    },
  })
</script>

<style scoped lang="scss">
  .video-container {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    height: 100%;

    .error-actions {
      display: flex;
      gap: 1rem;
      margin-top: 1rem;
      margin-bottom: 1.5rem;
    }
  }

  .video-stage {
    flex: 1;
    min-height: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
  }

  .video-wrapper {
    position: relative;
    background-color: #000;
    border-radius: var(--border-radius-large);
    overflow: hidden;
    cursor: pointer;
  }
</style>
