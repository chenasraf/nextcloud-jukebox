<template>
  <footer class="jukebox-player">
    <LyricsPanel
      v-if="showLyrics && currentTrackId !== null"
      :track-id="currentTrackId"
      @close="showLyrics = false" />
    <div class="controls">
      <NcButton
        variant="tertiary"
        aria-label="Previous"
        size="normal"
        @click="playback.prev"
        :disabled="isLoading">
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
        :disabled="isLoading">
        <template #icon>
          <SkipNext :size="20" />
        </template>
      </NcButton>

      <QueuePopover v-model:shown="showQueue" :queue="queue">
        <template #trigger>
          <NcButton variant="tertiary" aria-label="Queue" size="normal" @click="toggleQueue">
            <template #icon>
              <PlaylistMusic :size="20" />
            </template>
          </NcButton>
        </template>
      </QueuePopover>

      <NcButton
        v-if="currentTrackId !== null"
        variant="tertiary"
        size="normal"
        :pressed="showLyrics"
        :aria-label="t('jukebox', 'Lyrics')"
        :title="t('jukebox', 'Lyrics')"
        @click="showLyrics = !showLyrics">
        <template #icon>
          <TextBoxOutline :size="20" />
        </template>
      </NcButton>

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

    <div class="seekbar-row">
      <span class="time">{{ displayedCurrentTime }}</span>
      <div ref="seekbarRef" class="seekbar" @pointerdown="startSeek">
        <div class="seekbar-fill" :style="{ width: effectiveSeekPercent * 100 + '%' }"></div>
      </div>
      <span class="time" v-if="Number.isFinite(playback.duration)">{{ formattedDuration }}</span>
    </div>
  </footer>
</template>

<script lang="ts">
  import { defineComponent, ref, computed, onBeforeUnmount } from 'vue'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import QueuePopover from '@/components/media/QueuePopover.vue'
  import rawPlayback, { type Playable } from '@/composables/usePlayback'
  import { formatDuration } from '@/utils/time'

  import SkipPrevious from '@icons/SkipPrevious.vue'
  import SkipNext from '@icons/SkipNext.vue'
  import Play from '@icons/Play.vue'
  import Pause from '@icons/Pause.vue'
  import PlaylistMusic from '@icons/PlaylistMusic.vue'
  import VolumeHigh from '@icons/VolumeHigh.vue'
  import TextBoxOutline from '@icons/TextBoxOutline.vue'
  import LyricsPanel from '@/components/media/LyricsPanel.vue'
  import VolumeMedium from '@icons/VolumeMedium.vue'
  import VolumeLow from '@icons/VolumeLow.vue'
  import VolumeOff from '@icons/VolumeOff.vue'
  import { t } from '@nextcloud/l10n'

  export default defineComponent({
    name: 'MediaControls',
    components: {
      NcButton,
      NcLoadingIcon,
      QueuePopover,
      SkipPrevious,
      SkipNext,
      Play,
      Pause,
      PlaylistMusic,
      VolumeHigh,
      TextBoxOutline,
      LyricsPanel,
      VolumeMedium,
      VolumeLow,
      VolumeOff,
    },
    setup() {
      const showQueue = ref(false)
      const isDragging = ref(false)
      const seekPercent = ref(0)
      const cachedDuration = ref(0)

      const seekbarRef = ref<HTMLElement | null>(null)
      let lastPointerX = 0

      const playback = {
        ...rawPlayback,
        queue: computed(() => rawPlayback.queue.value as unknown[] as Playable[]),
        isPlaying: computed(() => rawPlayback.isPlaying.value),
        isLoading: computed(() => rawPlayback.loading.value),
        currentTime: computed(() => rawPlayback.currentTime.value),
        duration: computed(() => rawPlayback.duration.value),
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
        console.log('Seek start')
        isDragging.value = true
        cachedDuration.value = playback.duration.value
        updateSeekPosition(event)
        window.addEventListener('pointermove', updateSeekPosition)
        window.addEventListener('pointerup', stopSeek)
      }

      function applySeek() {
        if (cachedDuration.value <= 0) return
        const newTime = seekPercent.value * cachedDuration.value
        console.log(`Seek commit to ${newTime.toFixed(2)}s (of ${cachedDuration.value}s)`)
        playback.setSeek(newTime)
      }

      function stopSeek() {
        if (!isDragging.value) return
        console.log('Seek end')
        applySeek()
        isDragging.value = false
        window.removeEventListener('pointermove', updateSeekPosition)
        window.removeEventListener('pointerup', stopSeek)
      }

      onBeforeUnmount(() => {
        stopSeek()
      })

      const showLyrics = ref(false)
      // Lyrics are for songs; the button hides for podcasts, audiobooks and radio
      const currentTrackId = computed(() => {
        const media = rawPlayback.currentMedia.value
        return media?.type === 'track' ? (media.id as number | string) : null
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

      return {
        showLyrics,
        currentTrackId,
        volume,
        isSilent,
        onVolumeInput,
        toggleMute,
        t,
        showQueue,
        toggleQueue: () => {
          showQueue.value = !showQueue.value
        },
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
    padding: 0.5rem;
    border-top: 1px solid var(--color-border);
    background: var(--color-background-light);
    z-index: 1;
    height: 160px;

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
    display: flex;
    align-items: center;
    gap: 0.25rem;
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
    padding: 0 1rem;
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
</style>
