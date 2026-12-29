<template>
  <Page
    placeholder="video"
    :loader="loader"
    :error-message="errorMessage"
    back-to="/videos"
    :back-label="t('jukebox', 'Back to videos')">
    <template #title>{{ name || t('jukebox', 'Show') }}</template>
    <template #title-actions><PlayShuffleButtons :items="playAll" /></template>

    <section v-for="season in seasons" :key="season.number" class="season">
      <h3>
        {{
          season.number > 0
            ? t('jukebox', 'Season {number}', { number: season.number })
            : t('jukebox', 'Specials')
        }}
        <span class="muted">{{
          n('jukebox', '%n episode', '%n episodes', season.episodes.length)
        }}</span>
        <NcButton variant="tertiary" @click="playSeason(season.episodes)">
          <template #icon><Play :size="20" /></template>
          {{ t('jukebox', 'Play season') }}
        </NcButton>
      </h3>
      <div class="video-gallery">
        <SelectableItem
          v-for="video in season.episodes"
          :key="video.id"
          :selection="selection"
          :item-key="String(video.id)"
          layout="card">
          <VideoGalleryItem :video="video" as-episode />
        </SelectableItem>
      </div>
    </section>
  </Page>
</template>

<script lang="ts">
  import PlayShuffleButtons from '@/components/PlayShuffleButtons.vue'
  import { computed, defineComponent, markRaw, ref } from 'vue'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection, type SelectionAction } from '@/composables/useSelection'
  import { forEachItem, playlistAction, queueActions } from '@/utils/selectionActions'
  import { useRoute } from 'vue-router'
  import { n, t } from '@nextcloud/l10n'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import Play from '@icons/Play.vue'
  import { axios } from '@/axios'
  import { useLoader } from '@/composables/useLoader'
  import playback, { type Playable } from '@/composables/usePlayback'
  import type { Video } from '@/models/media'
  import Page from '@/components/Page.vue'
  import VideoGalleryItem from '@/components/media/VideoGalleryItem.vue'

  export default defineComponent({
    name: 'SeriesView',
    components: { PlayShuffleButtons, SelectableItem, Page, VideoGalleryItem, NcButton, Play },
    setup() {
      const route = useRoute()
      const name = ref('')
      const videos = ref<Video[]>([])

      const loader = useLoader(
        async () => {
          const res = await axios.get(`/video/series/${route.params.slug}`)
          name.value = res.data.series
          videos.value = res.data.videos
        },
        { label: 'show' },
      )

      // Already in season and episode order from the server
      const seasons = computed(() => {
        const groups: { number: number; episodes: Video[] }[] = []
        for (const video of videos.value) {
          const number = video.season ?? 0
          const last = groups[groups.length - 1]
          if (last?.number === number) last.episodes.push(video)
          else groups.push({ number, episodes: [video] })
        }
        return groups
      })

      const playSeason = (episodes: Video[]) => {
        playback.overwriteQueue(
          episodes.map((video) => ({ type: 'video' as const, ...video })),
          0,
        )
      }

      const selection = useSelection(
        () => seasons.value.flatMap((s) => s.episodes),
        (video: Video) => String(video.id),
      )
      registerSelection(
        selection,
        computed((): SelectionAction<Video>[] => [
          ...queueActions((video: Video) => ({ type: 'video' as const, ...video })),
          playlistAction((video: Video) => ({ type: 'video' as const, id: video.id })),
        ]),
      )

      // Everything the page lists, in its order, for Play all and Shuffle all
      const playAll = computed(() =>
        seasons.value.flatMap((s) => s.episodes).map((v): Playable => ({ type: 'video', ...v })),
      )

      return {
        playAll,
        selection,
        name,
        seasons,
        loader,
        playSeason,
        errorMessage: t('jukebox', 'Couldn’t load this show'),
        n,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .season h3 {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    margin: 1rem 1rem 0;
  }

  .muted {
    color: var(--color-text-maxcontrast);
    font-size: 0.8em;
    font-weight: normal;
  }

  .video-gallery {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 1rem;
    padding: 1rem;
  }
</style>
