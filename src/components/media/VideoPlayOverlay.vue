<template>
  <div v-if="isPaused" class="video-play-overlay" :class="{ 'video-play-overlay--small': small }">
    <NcButton
      class="video-play-button"
      variant="primary"
      :aria-label="t('jukebox', 'Play')"
      @click.stop="togglePlay">
      <template #icon><Play :size="small ? 24 : 36" /></template>
    </NcButton>
  </div>
</template>

<script lang="ts">
  import { defineComponent } from 'vue'
  import { t } from '@nextcloud/l10n'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import Play from '@icons/Play.vue'
  import { useVideoPlayer } from '@/composables/useVideoPlayer'

  /** The app's own play button over a paused video, in place of video.js's */
  export default defineComponent({
    name: 'VideoPlayOverlay',
    components: { NcButton, Play },
    props: {
      small: { type: Boolean, default: false },
    },
    setup() {
      const { isPaused, togglePlay } = useVideoPlayer()
      return { isPaused, togglePlay, t }
    },
  })
</script>

<style scoped lang="scss">
  .video-play-overlay {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgb(0 0 0 / 25%);
    z-index: 2;
    // Clicks on the scrim reach the video below, which toggles playback itself
    pointer-events: none;
  }

  .video-play-button {
    pointer-events: auto;
    --size: 4.5rem;
    width: var(--size) !important;
    min-width: var(--size) !important;
    height: var(--size) !important;
    padding: 0 !important;
    border-radius: 50% !important;
  }

  .video-play-overlay--small .video-play-button {
    --size: 3rem;
  }
</style>

<style lang="scss">
  // video.js's own controls show only in fullscreen; there they take the app's colours
  .video-js.vjs-fullscreen {
    .vjs-control-bar {
      background: rgb(0 0 0 / 60%);
    }

    .vjs-play-progress,
    .vjs-volume-level {
      background-color: var(--color-primary-element);
    }

    .vjs-slider {
      background-color: rgb(255 255 255 / 25%);
    }

    .vjs-load-progress div {
      background: rgb(255 255 255 / 30%);
    }
  }
</style>
