<template>
  <Page
    :loader="loader"
    :error-message="t('jukebox', 'Couldn’t load this video')"
    back-to="/youtube"
    :back-label="t('jukebox', 'Back to YouTube')">
    <template #title>{{ video?.title || t('jukebox', 'YouTube video') }}</template>

    <div v-if="video" class="watch">
      <!-- The space left for the video; YouTube's player is laid over the box in it -->
      <div ref="stageElement" class="watch__stage">
        <div ref="anchorElement" class="watch__anchor" :style="fitStyle"></div>
      </div>
      <div class="watch__details">
        <a
          v-if="video.channelName"
          class="watch__channel"
          :href="video.channelUrl ?? undefined"
          target="_blank"
          rel="noopener noreferrer">
          {{ video.channelName }}
        </a>
        <NcButton variant="tertiary" :href="video.url" target="_blank">
          <template #icon><OpenInNew :size="20" /></template>
          {{ t('jukebox', 'Open on YouTube') }}
        </NcButton>
      </div>
    </div>
  </Page>
</template>

<script lang="ts">
  import { computed, defineComponent, onUnmounted, ref, watch } from 'vue'
  import { useRoute } from 'vue-router'
  import { t } from '@nextcloud/l10n'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import OpenInNew from '@icons/OpenInNew.vue'
  import { axios } from '@/axios'
  import { useLoader } from '@/composables/useLoader'
  import playback from '@/composables/usePlayback'
  import { useYouTubePlayer } from '@/composables/useYouTubePlayer'
  import Page from '@/components/Page.vue'
  import type { YouTubeVideo } from '@/models/media'

  export default defineComponent({
    name: 'YouTubeVideoView',
    components: { Page, NcButton, OpenInNew },
    setup() {
      const route = useRoute()
      const youTube = useYouTubePlayer()
      const video = ref<YouTubeVideo | null>(null)

      const loader = useLoader(
        async () => {
          const res = await axios.get(`/youtube/${route.params.id}`)
          video.value = res.data
          const current = playback.currentMedia.value
          // Opening the page of the video already playing leaves it playing
          if (current?.type === 'youtube' && current.id === video.value!.id) {
            if (youTube.dismissed.value) youTube.play(current)
            return
          }
          playback.overwriteQueue([{ type: 'youtube', ...video.value! }], 0)
        },
        { label: 'YouTube video' },
      )

      // The video takes as much of the space as a 16:9 picture can
      const stageElement = ref<HTMLElement | null>(null)
      const anchorElement = ref<HTMLElement | null>(null)
      const stageSize = ref({ width: 0, height: 0 })
      const stageObserver = new ResizeObserver(([entry]) => {
        if (entry)
          stageSize.value = { width: entry.contentRect.width, height: entry.contentRect.height }
      })
      watch(stageElement, (element, previous) => {
        if (previous) stageObserver.unobserve(previous)
        if (element) stageObserver.observe(element)
      })
      const fitStyle = computed(() => {
        const { width, height } = stageSize.value
        if (!width || !height) return {}
        const ratio = 16 / 9
        const fitWidth = Math.min(width, height * ratio)
        return { width: `${Math.floor(fitWidth)}px`, height: `${Math.floor(fitWidth / ratio)}px` }
      })

      // Vue clears the template ref before onUnmounted, so the element is kept here
      let anchored: HTMLElement | null = null
      watch(anchorElement, (element) => {
        anchored = element
        youTube.anchor.value = element
      })
      // Going from one video's page straight to another's keeps this page
      watch(
        () => route.params.id,
        (id, previous) => id && id !== previous && loader.reload(),
      )
      onUnmounted(() => {
        stageObserver.disconnect()
        if (youTube.anchor.value === anchored) youTube.anchor.value = null
      })

      return { t, loader, video, stageElement, anchorElement, fitStyle }
    },
  })
</script>

<style scoped lang="scss">
  .watch {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    height: 100%;
  }

  .watch__stage {
    flex: 1;
    min-height: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
  }

  .watch__anchor {
    background: #000;
    border-radius: var(--border-radius-large);
  }

  .watch__details {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
  }

  .watch__channel {
    font-weight: bold;
    padding-inline-start: 0.5rem;

    &:hover,
    &:focus-visible {
      text-decoration: underline;
    }
  }
</style>
