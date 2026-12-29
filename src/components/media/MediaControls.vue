<template>
  <footer ref="barRef" class="jukebox-player">
    <div class="player-main">
      <NowPlaying class="zone-now" />

      <div class="controls zone-transport">
        <NcButton
          v-if="!narrow"
          variant="tertiary"
          size="normal"
          :pressed="shuffle"
          :aria-label="t('jukebox', 'Shuffle')"
          :title="shuffle ? t('jukebox', 'Shuffle is on') : t('jukebox', 'Shuffle')"
          @click="rawPlayback.setShuffle(!shuffle)">
          <!-- The same icon on or off: the pressed look says which -->
          <template #icon><ShuffleVariant :size="20" /></template>
        </NcButton>
        <NcButton
          v-if="skips"
          variant="tertiary"
          size="normal"
          :aria-label="n('jukebox', 'Back %n second', 'Back %n seconds', skips.back)"
          :title="n('jukebox', 'Back %n second', 'Back %n seconds', skips.back)"
          @click="rawPlayback.seekBy(-skips.back)">
          <template #icon><component :is="REWIND[skips.back]" :size="20" /></template>
        </NcButton>
        <NcButton
          variant="tertiary"
          aria-label="Previous"
          size="normal"
          @click="playback.prev"
          :disabled="isLoading || !canPrev">
          <template #icon>
            <SkipPrevious :size="20" />
          </template>
        </NcButton>

        <NcButton
          class="play-button"
          variant="primary"
          aria-label="Play/Pause"
          size="normal"
          @click="playback.togglePlay"
          :disabled="isLoading">
          <template #icon>
            <NcLoadingIcon v-if="isLoading" :size="24" />
            <Play v-else-if="!isPlaying" :size="24" />
            <Pause v-else :size="24" />
          </template>
        </NcButton>

        <NcButton
          variant="tertiary"
          aria-label="Next"
          size="normal"
          @click="playback.next"
          :disabled="isLoading || !canNext">
          <template #icon>
            <SkipNext :size="20" />
          </template>
        </NcButton>
        <NcButton
          v-if="skips"
          variant="tertiary"
          size="normal"
          :aria-label="n('jukebox', 'Ahead %n second', 'Ahead %n seconds', skips.forward)"
          :title="n('jukebox', 'Ahead %n second', 'Ahead %n seconds', skips.forward)"
          @click="rawPlayback.seekBy(skips.forward)">
          <template #icon><component :is="FAST_FORWARD[skips.forward]" :size="20" /></template>
        </NcButton>
        <NcButton
          v-if="!narrow"
          variant="tertiary"
          size="normal"
          :pressed="repeat"
          :aria-label="t('jukebox', 'Repeat')"
          :title="repeat ? t('jukebox', 'Repeat is on') : t('jukebox', 'Repeat')"
          @click="rawPlayback.toggleRepeat()">
          <template #icon><Repeat :size="20" /></template>
        </NcButton>
      </div>

      <div class="controls zone-end">
        <NcButton
          v-if="showFullscreen"
          variant="tertiary"
          size="normal"
          :pressed="isFullscreen"
          :aria-label="isFullscreen ? t('jukebox', 'Exit fullscreen') : t('jukebox', 'Fullscreen')"
          :title="isFullscreen ? t('jukebox', 'Exit fullscreen') : t('jukebox', 'Fullscreen')"
          @click="toggleFullscreen">
          <template #icon>
            <FullscreenExit v-if="isFullscreen" :size="20" />
            <Fullscreen v-else :size="20" />
          </template>
        </NcButton>

        <NcButton
          variant="tertiary"
          size="normal"
          :pressed="sidebar.isShowing('info')"
          :aria-label="t('jukebox', 'Info')"
          :title="t('jukebox', 'Info')"
          @click="sidebar.toggle('info')">
          <template #icon>
            <InformationOutline :size="20" />
          </template>
        </NcButton>

        <NcButton
          variant="tertiary"
          size="normal"
          :pressed="sidebar.isShowing('queue')"
          :aria-label="t('jukebox', 'Queue')"
          :title="t('jukebox', 'Queue')"
          @click="sidebar.toggle('queue')">
          <template #icon>
            <PlaylistMusic :size="20" />
          </template>
        </NcButton>

        <NcButton
          v-if="sidebar.hasLyrics.value"
          variant="tertiary"
          size="normal"
          :pressed="sidebar.isShowing('lyrics')"
          :aria-label="t('jukebox', 'Lyrics')"
          :title="t('jukebox', 'Lyrics')"
          @click="sidebar.toggle('lyrics')">
          <template #icon>
            <TextBoxOutline :size="20" />
          </template>
        </NcButton>

        <NcActions
          :aria-label="t('jukebox', 'Speed and sleep timer')"
          :title="sleepLabel || t('jukebox', 'Speed and sleep timer')"
          :class="{ 'sleep-active': sleepUntil !== null }">
          <template #icon>
            <TimerOutline v-if="sleepUntil !== null" :size="20" />
            <DotsHorizontal v-else :size="20" />
          </template>
          <template v-if="spoken">
            <NcActionCaption :name="t('jukebox', 'Speed')" />
            <NcActionRadio
              v-for="rate in rawPlayback.speeds"
              :key="'speed-' + rate"
              name="playback-speed"
              :value="String(rate)"
              :model-value="String(speed)"
              @update:model-value="rawPlayback.setSpeed(rate)">
              {{ rate === 1 ? t('jukebox', 'Normal') : `${rate}×` }}
            </NcActionRadio>
          </template>
          <!-- On a narrow bar, shuffle and repeat move in here -->
          <template v-if="narrow">
            <NcActionCheckbox
              :model-value="shuffle"
              @update:model-value="rawPlayback.setShuffle($event)">
              {{ t('jukebox', 'Shuffle') }}
            </NcActionCheckbox>
            <NcActionCheckbox
              :model-value="repeat"
              @update:model-value="rawPlayback.toggleRepeat()">
              {{ t('jukebox', 'Repeat') }}
            </NcActionCheckbox>
          </template>
          <NcActionCaption :name="sleepLabel || t('jukebox', 'Sleep timer')" />
          <NcActionRadio
            v-for="option in sleepOptions"
            :key="'sleep-' + option.value"
            name="sleep-timer"
            :value="option.value"
            :model-value="sleepChoice"
            @update:model-value="chooseSleep(option.value)">
            {{ option.label }}
          </NcActionRadio>
        </NcActions>

        <div class="volume">
          <NcButton
            variant="tertiary"
            size="normal"
            :aria-label="isSilent ? t('jukebox', 'Unmute') : t('jukebox', 'Mute')"
            :title="isSilent ? t('jukebox', 'Unmute') : t('jukebox', 'Mute')"
            @click="toggleMute">
            <template #icon>
              <VolumeOff v-if="isSilent" :size="20" />
              <VolumeLow v-else-if="volume < 0.34" :size="20" />
              <VolumeMedium v-else-if="volume < 0.67" :size="20" />
              <VolumeHigh v-else :size="20" />
            </template>
          </NcButton>
          <div class="volume-popover">
            <input
              class="volume-slider"
              type="range"
              min="0"
              max="100"
              step="1"
              :value="isSilent ? 0 : Math.round(volume * 100)"
              :aria-label="t('jukebox', 'Volume')"
              :aria-valuetext="isSilent ? t('jukebox', 'Muted') : `${Math.round(volume * 100)}%`"
              :style="{ '--volume': `${isSilent ? 0 : volume * 100}%` }"
              @input="onVolumeInput" />
          </div>
        </div>
      </div>

      <div class="seekbar-row zone-seek">
        <span class="time">{{ displayedCurrentTime }}</span>
        <div ref="seekbarRef" class="seekbar" @pointerdown="startSeek">
          <div class="seekbar-fill" :style="{ width: effectiveSeekPercent * 100 + '%' }"></div>
        </div>
        <span class="time" v-if="Number.isFinite(playback.duration)">{{ formattedDuration }}</span>
      </div>
    </div>
  </footer>
</template>

<script lang="ts">
  import { defineComponent, ref, computed, markRaw, onBeforeUnmount, onMounted, watch } from 'vue'
  import NcActionCheckbox from '@nextcloud/vue/components/NcActionCheckbox'
  import ShuffleVariant from '@icons/ShuffleVariant.vue'
  import Repeat from '@icons/Repeat.vue'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import rawPlayback, { type Playable } from '@/composables/usePlayback'
  import { formatDuration } from '@/utils/time'

  import SkipPrevious from '@icons/SkipPrevious.vue'
  import SkipNext from '@icons/SkipNext.vue'
  import Play from '@icons/Play.vue'
  import Pause from '@icons/Pause.vue'
  import PlaylistMusic from '@icons/PlaylistMusic.vue'
  import VolumeHigh from '@icons/VolumeHigh.vue'
  import TextBoxOutline from '@icons/TextBoxOutline.vue'
  import InformationOutline from '@icons/InformationOutline.vue'
  import { useSidebar } from '@/composables/useSidebar'
  import { useVideoPlayer } from '@/composables/useVideoPlayer'
  import { useYouTubePlayer } from '@/composables/useYouTubePlayer'
  import Fullscreen from '@icons/Fullscreen.vue'
  import FullscreenExit from '@icons/FullscreenExit.vue'
  import NcActions from '@nextcloud/vue/components/NcActions'
  import NcActionCaption from '@nextcloud/vue/components/NcActionCaption'
  import NcActionRadio from '@nextcloud/vue/components/NcActionRadio'
  import Rewind5 from '@icons/Rewind5.vue'
  import Rewind10 from '@icons/Rewind10.vue'
  import Rewind15 from '@icons/Rewind15.vue'
  import Rewind30 from '@icons/Rewind30.vue'
  import Rewind45 from '@icons/Rewind45.vue'
  import Rewind60 from '@icons/Rewind60.vue'
  import FastForward5 from '@icons/FastForward5.vue'
  import FastForward10 from '@icons/FastForward10.vue'
  import FastForward15 from '@icons/FastForward15.vue'
  import FastForward30 from '@icons/FastForward30.vue'
  import FastForward45 from '@icons/FastForward45.vue'
  import FastForward60 from '@icons/FastForward60.vue'
  import TimerOutline from '@icons/TimerOutline.vue'
  import DotsHorizontal from '@icons/DotsHorizontal.vue'
  import NowPlaying from '@/components/media/NowPlaying.vue'
  import VolumeMedium from '@icons/VolumeMedium.vue'
  import VolumeLow from '@icons/VolumeLow.vue'
  import VolumeOff from '@icons/VolumeOff.vue'
  import { n, t } from '@nextcloud/l10n'

  /** The skip icons carry their number of seconds */
  const REWIND = markRaw({
    5: Rewind5,
    10: Rewind10,
    15: Rewind15,
    30: Rewind30,
    45: Rewind45,
    60: Rewind60,
  })
  const FAST_FORWARD = markRaw({
    5: FastForward5,
    10: FastForward10,
    15: FastForward15,
    30: FastForward30,
    45: FastForward45,
    60: FastForward60,
  })

  export default defineComponent({
    name: 'MediaControls',
    components: {
      Fullscreen,
      FullscreenExit,
      NcButton,
      NcLoadingIcon,
      SkipPrevious,
      SkipNext,
      Play,
      Pause,
      PlaylistMusic,
      VolumeHigh,
      TextBoxOutline,
      InformationOutline,
      NowPlaying,
      NcActions,
      NcActionCaption,
      NcActionRadio,
      TimerOutline,
      DotsHorizontal,
      VolumeMedium,
      VolumeLow,
      VolumeOff,
      NcActionCheckbox,
      ShuffleVariant,
      Repeat,
    },
    setup() {
      const isDragging = ref(false)
      const seekPercent = ref(0)
      const cachedDuration = ref(0)

      const seekbarRef = ref<HTMLElement | null>(null)
      // The phone sidebar and the mini video player sit on top of the bar, whatever its height
      const barRef = ref<HTMLElement | null>(null)
      const publishHeight = (height: number) =>
        document.documentElement.style.setProperty(
          '--jukebox-player-height',
          `${Math.ceil(height)}px`,
        )
      // Too narrow for shuffle and repeat beside the transport: they go in the menu
      const narrow = ref(false)
      const barObserver = new ResizeObserver(([entry]) => {
        if (!entry) return
        publishHeight(
          entry.borderBoxSize?.[0]?.blockSize ?? entry.target.getBoundingClientRect().height,
        )
        narrow.value =
          (entry.borderBoxSize?.[0]?.inlineSize ?? entry.target.getBoundingClientRect().width) <=
          520
      })
      onMounted(() => {
        if (barRef.value) barObserver.observe(barRef.value)
      })
      onBeforeUnmount(() => barObserver.disconnect())
      let lastPointerX = 0

      // An item that's part of a longer file, such as one audiobook chapter,
      // shows its own timeline: from its start to its end, not the whole file's
      const clip = computed(() => {
        const media = rawPlayback.currentMedia.value
        const start = typeof media?.startAt === 'number' ? media.startAt : 0
        return typeof media?.endAt === 'number' && media.endAt > start
          ? { start, length: media.endAt - start }
          : null
      })

      const playback = {
        ...rawPlayback,
        queue: computed(() => rawPlayback.queue.value as unknown[] as Playable[]),
        isPlaying: computed(() => rawPlayback.isPlaying.value),
        isLoading: computed(() => rawPlayback.loading.value),
        currentTime: computed(() =>
          clip.value
            ? Math.min(
                clip.value.length,
                Math.max(0, rawPlayback.currentTime.value - clip.value.start),
              )
            : rawPlayback.currentTime.value,
        ),
        duration: computed(() => clip.value?.length ?? rawPlayback.duration.value),
        setSeek: (time: number) => rawPlayback.setSeek((clip.value?.start ?? 0) + time),
      }

      const formattedCurrentTime = computed(() => formatDuration(playback.currentTime.value))
      const formattedDuration = computed(() => formatDuration(playback.duration.value))
      const displayedCurrentTime = computed(() =>
        isDragging.value
          ? formatDuration(seekPercent.value * cachedDuration.value)
          : formattedCurrentTime.value,
      )
      const effectiveSeekPercent = computed(() =>
        isDragging.value ? seekPercent.value : playback.currentTime.value / playback.duration.value,
      )

      function updateSeekPosition(event: PointerEvent) {
        if (!seekbarRef.value || playback.duration.value <= 0) return

        const rect = seekbarRef.value.getBoundingClientRect()
        const offsetX = event.clientX - rect.left
        const percent = Math.min(Math.max(offsetX / rect.width, 0), 1)
        seekPercent.value = percent
        lastPointerX = event.clientX
      }

      function startSeek(event: PointerEvent) {
        isDragging.value = true
        cachedDuration.value = playback.duration.value
        updateSeekPosition(event)
        window.addEventListener('pointermove', updateSeekPosition)
        window.addEventListener('pointerup', stopSeek)
      }

      function applySeek() {
        if (cachedDuration.value <= 0) return
        const newTime = seekPercent.value * cachedDuration.value
        playback.setSeek(newTime)
      }

      function stopSeek() {
        if (!isDragging.value) return
        applySeek()
        isDragging.value = false
        window.removeEventListener('pointermove', updateSeekPosition)
        window.removeEventListener('pointerup', stopSeek)
      }

      onBeforeUnmount(() => {
        stopSeek()
      })

      const sidebar = useSidebar()
      const videoPlayer = useVideoPlayer()
      const youTube = useYouTubePlayer()
      const isYouTube = computed(() => rawPlayback.currentMedia.value?.type === 'youtube')
      const showFullscreen = computed(
        () =>
          isYouTube.value ||
          (rawPlayback.currentMedia.value?.type === 'video' && videoPlayer.isInitialized.value),
      )
      // Podcasts and audiobooks get speed and skip controls; songs, radio and video don't
      const spoken = computed(() => {
        const type = rawPlayback.currentMedia.value?.type
        return type === 'podcast' || type === 'audiobook'
      })
      const speed = computed(() => rawPlayback.speed.value)
      const sleepUntil = computed(() => rawPlayback.sleepUntil.value)
      const sleepChoice = ref('off')
      const sleepOptions = [
        { value: 'off', label: t('jukebox', 'Off') },
        ...[15, 30, 45, 60].map((minutes) => ({
          value: String(minutes),
          label: n('jukebox', 'In %n minute', 'In %n minutes', minutes),
        })),
        { value: 'end', label: t('jukebox', 'When this one ends') },
      ]
      const chooseSleep = (value: string) => {
        sleepChoice.value = value
        rawPlayback.setSleepTimer(value === 'off' ? null : value === 'end' ? 'end' : Number(value))
      }
      // The timer runs out on its own; the menu shows Off again then
      watch(sleepUntil, (until) => {
        if (until === null) sleepChoice.value = 'off'
      })
      // Minutes left, refreshed while the timer runs
      const now = ref(Date.now())
      const clock = window.setInterval(() => (now.value = Date.now()), 20_000)
      onBeforeUnmount(() => window.clearInterval(clock))
      const sleepLabel = computed(() => {
        const until = sleepUntil.value
        if (until === 'end') return t('jukebox', 'Stops when this one ends')
        if (typeof until !== 'number') return ''
        const minutes = Math.max(1, Math.ceil((until - now.value) / 60_000))
        return n('jukebox', 'Stops in %n minute', 'Stops in %n minutes', minutes)
      })
      const volume = computed(() => rawPlayback.volume.value)
      const isSilent = computed(() => rawPlayback.muted.value || rawPlayback.volume.value === 0)
      const onVolumeInput = (event: Event) =>
        rawPlayback.setVolume(Number((event.target as HTMLInputElement).value) / 100)
      // Unmuting a player turned all the way down brings it back to half volume
      const toggleMute = () => {
        if (rawPlayback.volume.value === 0) rawPlayback.setVolume(0.5)
        else rawPlayback.toggleMute()
      }

      const skips = computed(() => rawPlayback.skips.value)

      return {
        narrow,
        shuffle: computed(() => rawPlayback.shuffle.value),
        repeat: computed(() => rawPlayback.repeat.value),
        skips,
        REWIND,
        FAST_FORWARD,
        n,
        canPrev: rawPlayback.canPrev,
        canNext: rawPlayback.canNext,
        showFullscreen,

        isFullscreen: computed(() =>
          isYouTube.value ? youTube.isFullscreen.value : videoPlayer.isFullscreen.value,
        ),

        toggleFullscreen: () =>
          isYouTube.value ? youTube.toggleFullscreen() : videoPlayer.toggleFullscreen(),
        barRef,
        rawPlayback,
        spoken,
        speed,
        sleepUntil,
        sleepChoice,
        sleepOptions,
        chooseSleep,
        sleepLabel,
        sidebar,
        volume,
        isSilent,
        onVolumeInput,
        toggleMute,
        t,
        playback,
        queue: playback.queue,
        isPlaying: playback.isPlaying,
        currentTime: playback.currentTime,
        duration: playback.duration,
        isLoading: playback.isLoading,
        formattedCurrentTime,
        displayedCurrentTime,
        formattedDuration,
        effectiveSeekPercent,
        startSeek,
        seekbarRef,
      }
    },
  })
</script>

<style lang="scss">
  .jukebox-player {
    position: relative;
    flex-shrink: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    // As tall as its contents, plus the phone's home indicator where there is one
    padding: 0.5rem 0.5rem max(0.25rem, env(safe-area-inset-bottom));
    gap: 0.25rem;
    border-top: 1px solid var(--color-border);
    background: var(--color-background-light);
    z-index: 1;
    // NowPlaying narrows with the bar, not the window, since a sidebar can sit beside it
    container: jukebox-player / inline-size;

    // The cover sits beside the title and the controls, which stack; the seek
    // bar runs the bar's full width beneath
    .player-main {
      width: 100%;
      display: grid;
      grid-template-columns: auto minmax(0, 1fr) auto;
      grid-template-areas:
        'cover text text'
        'cover transport end'
        'seek seek seek';
      align-items: center;
      column-gap: 1rem;
      row-gap: 0.25rem;
      padding: 0 0.5rem;
    }

    // Its cover and text take their own places in the grid
    .zone-now {
      display: contents;
    }

    .now-cover {
      grid-area: cover;
    }

    .now-playing .now-cover {
      width: var(--jukebox-cover-size, 88px);
      height: var(--jukebox-cover-size, 88px);
    }

    .now-text,
    .now-nothing {
      grid-area: text;
      align-self: end;
    }

    .zone-transport {
      grid-area: transport;
    }

    .zone-end {
      grid-area: end;
      justify-content: flex-end;
    }

    // The toggles are a group of their own, set closer than the transport
    .controls.zone-end {
      gap: 0.125rem;
    }

    .zone-seek {
      grid-area: seek;
    }

    .controls {
      display: flex;
      flex-direction: row;
      align-items: center;
      gap: 1rem;

      button {
        border-radius: 50%;
        height: var(--button-size) !important;
        width: var(--button-size) !important;
        display: flex;
        align-items: center;
        justify-content: center;
      }

      .play-button {
        --button-size: 3.5rem;
        font-size: 1.25rem;
      }
    }
  }

  .jukebox-player .volume {
    position: relative;
    display: flex;
    align-items: center;
    gap: 0.25rem;
  }

  // Beside the mute button where there's room; the slider sits in the row
  .jukebox-player .volume-popover {
    display: contents;
  }

  // Narrow bars: the slider stands up in a popover over the mute button, shown
  // while the pointer or focus is on either
  @container jukebox-player (max-width: 720px) {
    .jukebox-player .volume-popover {
      display: none;
      position: absolute;
      bottom: 100%;
      left: 50%;
      transform: translateX(-50%);
      // The padding bridges the gap to the button, so moving up to the slider
      // doesn't leave the hover
      padding: 0.75rem 0.75rem 0.5rem;
      border-radius: var(--border-radius-large);
      border: 1px solid var(--color-border);
      background: var(--color-main-background);
      box-shadow: 0 2px 8px rgb(0 0 0 / 30%);
      z-index: 10;
    }

    .jukebox-player .volume:hover .volume-popover,
    .jukebox-player .volume:focus-within .volume-popover {
      display: flex;
    }

    .jukebox-player .volume-slider {
      writing-mode: vertical-lr;
      direction: rtl;
      width: 4px;
      height: 6rem;
      background: linear-gradient(
        to top,
        var(--color-primary-element) var(--volume),
        var(--color-border-dark) var(--volume)
      );
    }
  }

  @container jukebox-player (max-width: 520px) {
    // The bar is the container, so the size goes on what's inside it
    .jukebox-player .player-main {
      --jukebox-cover-size: 72px;
    }

    .jukebox-player .player-main,
    .jukebox-player .controls {
      gap: 0.25rem;
    }

    .jukebox-player .controls button {
      --button-size: 36px;
    }

    .jukebox-player .controls .play-button {
      --button-size: 44px;
    }
  }

  // Phones: the cover and title share the top row, the seek bar comes next,
  // then the controls get the full width: the transport at the start and the
  // toggles at the end, moving to their own row as a group when the two don't
  // fit, rather than squeezing the transport
  @container jukebox-player (max-width: 512px) {
    // The bar is the container, so the size goes on what's inside it
    .jukebox-player .player-main {
      --jukebox-cover-size: 48px;
    }

    .jukebox-player .player-main {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      column-gap: 0.75rem;
      row-gap: 0.25rem;
      padding: 0;
    }

    .jukebox-player .now-cover {
      flex: 0 0 auto;
    }

    .jukebox-player .now-text,
    .jukebox-player .now-nothing {
      flex: 1 1 0;
      align-self: center;
    }

    .jukebox-player .zone-seek {
      flex: 1 0 100%;
      order: 1;
    }

    .jukebox-player .zone-transport {
      flex: 0 0 auto;
      order: 2;
    }

    .jukebox-player .zone-end {
      flex: 0 0 auto;
      margin-inline-start: auto;
      order: 2;
    }
  }

  .volume-slider {
    width: 6rem;
    height: 4px;
    min-height: 0;
    margin: 0;
    padding: 0;
    border: none;
    appearance: none;
    border-radius: 2px;
    background: linear-gradient(
      to right,
      var(--color-primary-element) var(--volume),
      var(--color-border-dark) var(--volume)
    );
    cursor: pointer;

    &::-webkit-slider-thumb {
      appearance: none;
      width: 12px;
      height: 12px;
      border-radius: 50%;
      background: var(--color-primary-element);
    }

    &::-moz-range-thumb {
      width: 12px;
      height: 12px;
      border: none;
      border-radius: 50%;
      background: var(--color-primary-element);
    }

    &:focus-visible {
      outline: 2px solid var(--color-primary-element);
      outline-offset: 4px;
    }
  }

  .seekbar-row {
    display: flex;
    align-items: center;
    width: 100%;
    gap: 0.5rem;
  }

  .seekbar {
    position: relative;
    width: 100%;
    height: 8px;
    border-radius: 4px;
    background: var(--color-border);
    cursor: pointer;
    flex: 1;
    user-select: none;
  }

  .seekbar-fill {
    position: absolute;
    height: 100%;
    left: 0;
    top: 0;
    border-radius: 4px;
    background: var(--color-primary);
    pointer-events: none;
  }

  .time {
    font-size: 0.85rem;
    width: 3rem;
    text-align: center;
    color: var(--color-text-light);
  }

  .jukebox-player .sleep-active button {
    color: var(--color-primary-element);
  }
</style>
