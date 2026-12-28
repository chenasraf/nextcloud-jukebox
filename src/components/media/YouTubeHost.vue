<template>
  <!-- Always in the page, so YouTube's frame never moves and never reloads: it
       sits over the watch page's video area, or floats in a corner elsewhere -->
  <div
    ref="host"
    class="youtube-host"
    :class="{ 'youtube-host--mini': mode === 'mini', 'youtube-host--hidden': mode === 'hidden' }"
    :style="mode === 'anchored' ? anchoredStyle : undefined">
    <div ref="frameBox" class="youtube-host__frame">
      <div ref="frameSlot" class="youtube-host__slot"></div>
      <div v-if="error" class="youtube-host__error">{{ error }}</div>
    </div>
    <div v-if="mode === 'mini'" class="youtube-host__info" @click="openPage">
      <span class="youtube-host__title">{{ title }}</span>
      <NcButton
        variant="tertiary"
        size="small"
        :aria-label="t('jukebox', 'Close the video')"
        @click.stop="dismiss">
        <template #icon><Close :size="20" /></template>
      </NcButton>
    </div>
  </div>
</template>

<script lang="ts">
  import { computed, defineComponent, onMounted, onUnmounted, ref, watch } from 'vue'
  import { useRouter } from 'vue-router'
  import { t } from '@nextcloud/l10n'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import Close from '@icons/Close.vue'
  import { useYouTubePlayer } from '@/composables/useYouTubePlayer'
  import playback from '@/composables/usePlayback'

  export default defineComponent({
    name: 'YouTubeHost',
    components: { NcButton, Close },
    setup() {
      const router = useRouter()
      const youTube = useYouTubePlayer()
      const host = ref<HTMLElement | null>(null)
      const frameBox = ref<HTMLElement | null>(null)
      const frameSlot = ref<HTMLElement | null>(null)

      onMounted(() => {
        // YouTube replaces this element with its frame; Vue renders nothing in
        // the slot, so it never touches the frame
        const mount = document.createElement('div')
        frameSlot.value!.appendChild(mount)
        youTube.setMount(mount, frameBox.value)
      })

      const mode = computed<'anchored' | 'mini' | 'hidden'>(() => {
        const media = playback.currentMedia.value
        if (!youTube.current.value || media?.type !== 'youtube') return 'hidden'
        if (youTube.anchor.value) return 'anchored'
        return youTube.dismissed.value ? 'hidden' : 'mini'
      })

      // Follows the watch page's video area each frame: it moves without
      // resizing when the navigation or the sidebar opens
      const rect = ref({ top: 0, left: 0, width: 0, height: 0 })
      let frame: number | undefined
      const follow = () => {
        const element = youTube.anchor.value
        if (!element) return
        const box = element.getBoundingClientRect()
        // Nextcloud's page wrappers make a fixed element relative to them, not
        // the window, so the offset is measured from where the host really is
        let originTop = 0
        let originLeft = 0
        if (host.value && mode.value === 'anchored') {
          const own = host.value.getBoundingClientRect()
          originTop = own.top - rect.value.top
          originLeft = own.left - rect.value.left
        }
        const next = {
          top: box.top - originTop,
          left: box.left - originLeft,
          width: box.width,
          height: box.height,
        }
        const r = rect.value
        if (
          next.top !== r.top ||
          next.left !== r.left ||
          next.width !== r.width ||
          next.height !== r.height
        ) {
          rect.value = next
        }
        frame = requestAnimationFrame(follow)
      }
      watch(
        youTube.anchor,
        (element) => {
          if (frame) cancelAnimationFrame(frame)
          frame = undefined
          if (element) follow()
        },
        { immediate: true },
      )
      onUnmounted(() => frame && cancelAnimationFrame(frame))

      const anchoredStyle = computed(() => ({
        top: `${rect.value.top}px`,
        left: `${rect.value.left}px`,
        width: `${rect.value.width}px`,
        height: `${rect.value.height}px`,
      }))

      const title = computed(() => String(youTube.current.value?.title ?? 'YouTube'))
      const openPage = () => {
        const media = youTube.current.value
        if (media) router.push(`/youtube/${media.id}`)
      }

      return {
        t,
        host,
        frameBox,
        frameSlot,
        mode,
        anchoredStyle,
        title,
        error: youTube.error,
        openPage,
        dismiss: youTube.dismiss,
      }
    },
  })
</script>

<style scoped lang="scss">
  .youtube-host {
    position: fixed;
    z-index: 10;
    background: #000;
    border-radius: var(--border-radius-large);
    overflow: hidden;
    display: flex;
    flex-direction: column;
  }

  .youtube-host--mini {
    // Just above the player bar, whatever its height
    bottom: calc(var(--jukebox-player-height, 160px) + 0.75rem);
    right: 20px;
    width: 320px;
    z-index: 9999;
    background: var(--color-main-background);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);

    .youtube-host__frame {
      flex: none;
      aspect-ratio: 16 / 9;
    }
  }

  // Out of sight but still in the page, so the frame isn't thrown away
  .youtube-host--hidden {
    top: 0;
    left: 0;
    width: 320px;
    height: 180px;
    visibility: hidden;
    pointer-events: none;
  }

  .youtube-host__frame {
    position: relative;
    flex: 1;
    min-height: 0;
    background: #000;
  }

  .youtube-host__slot,
  .youtube-host__slot :deep(iframe) {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    border: 0;
  }

  .youtube-host__error {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1rem;
    text-align: center;
    color: #fff;
    background: rgba(0, 0, 0, 0.85);
  }

  .youtube-host__info {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.25rem 0.25rem 0.25rem 0.75rem;
    background: var(--color-background-dark);
    cursor: pointer;
  }

  .youtube-host__title {
    flex: 1;
    min-width: 0;
    font-size: 0.85rem;
    font-weight: 500;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
</style>
