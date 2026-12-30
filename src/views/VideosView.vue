<template>
  <Page placeholder="video" :loader="loader" :error-message="errorMessage">
    <template #title> Videos </template>
    <template #title-actions>
      <PlayShuffleButtons :items="playAll" />
      <ScanButton kind="videos" :loader="loader" />
    </template>

    <template v-if="inProgress.length">
      <h4>{{ t('jukebox', 'Continue watching') }}</h4>
      <div class="video-gallery">
        <SelectableItem
          v-for="video in inProgress"
          :key="'continue-' + video.id"
          :selection="selection"
          :item-key="String(video.id)"
          layout="card">
          <VideoGalleryItem :video="video" />
        </SelectableItem>
      </div>
    </template>

    <template v-if="shows.length">
      <h4>{{ t('jukebox', 'Shows') }}</h4>
      <div class="video-gallery">
        <router-link v-for="show in shows" :key="show.name" :to="show.to" class="show-card">
          <img v-if="show.poster" :src="show.poster" alt="" loading="lazy" class="show-poster" />
          <Television v-else :size="96" class="show-poster show-poster--empty" />
          <span class="show-name">{{ show.name }}</span>
          <span class="show-count">{{ show.summary }}</span>
        </router-link>
      </div>
      <h4 v-if="otherVideos.length">{{ t('jukebox', 'Other videos') }}</h4>
    </template>

    <div class="video-gallery">
      <SelectableItem
        v-for="video in otherVideos"
        :key="video.id"
        :selection="selection"
        :item-key="String(video.id)"
        layout="card">
        <VideoGalleryItem :video="video" />
      </SelectableItem>
    </div>

    <EmptyLibrary v-if="!videos.length" kind="videos" />
  </Page>
</template>

<script lang="ts">
  import PlayShuffleButtons from '@/components/PlayShuffleButtons.vue'
  import { type Playable } from '@/composables/usePlayback'
  import { t } from '@nextcloud/l10n'
  import { useLoader } from '@/composables/useLoader'
  import { computed, defineComponent, markRaw, ref } from 'vue'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection, type SelectionAction } from '@/composables/useSelection'
  import { forEachItem, playlistAction, queueActions } from '@/utils/selectionActions'
  import { n } from '@nextcloud/l10n'
  import { hashedPath } from '@/utils/routing'
  import Television from '@icons/Television.vue'
  import { axios } from '@/axios'
  import { type Video } from '@/models/media'

  import VideoGalleryItem from '@/components/media/VideoGalleryItem.vue'
  import Page from '@/components/Page.vue'
  import ScanButton from '@/components/ScanButton.vue'
  import EmptyLibrary from '@/components/EmptyLibrary.vue'

  export default defineComponent({
    name: 'VideosView',
    components: {
      ScanButton,
      PlayShuffleButtons,
      SelectableItem,
      EmptyLibrary,
      VideoGalleryItem,
      Page,
      Television,
    },
    setup() {
      const videos = ref<Video[]>([])

      const loader = useLoader(
        async () => {
          const res = await axios.get('/video')
          videos.value = res.data.videos
        },
        { label: 'videos' },
      )
      const errorMessage = t('jukebox', 'Couldn’t load your videos')

      // Episodes gather under their show; everything else is listed on its own
      const shows = computed(() => {
        const byShow = new Map<string, Video[]>()
        for (const video of videos.value) {
          if (video.series) byShow.set(video.series, [...(byShow.get(video.series) ?? []), video])
        }
        return [...byShow]
          .sort(([a], [b]) => a.localeCompare(b))
          .map(([name, episodes]) => {
            const seasons = new Set(episodes.map((e) => e.season)).size
            const first = [...episodes].sort(
              (a, b) => (a.season ?? 0) - (b.season ?? 0) || (a.episode ?? 0) - (b.episode ?? 0),
            )[0]
            return {
              name,
              to: `/videos/series/${hashedPath(name)}`,
              poster: episodes.find((e) => e.thumbnail)?.thumbnail ?? first?.thumbnail ?? null,
              summary: [
                n('jukebox', '%n season', '%n seasons', seasons),
                n('jukebox', '%n episode', '%n episodes', episodes.length),
              ].join(' · '),
            }
          })
      })
      const otherVideos = computed(() => videos.value.filter((v) => !v.series))

      // Started and not finished, the most recently watched first; the list
      // above already has every video, so no second request
      const inProgress = computed(() =>
        videos.value
          .filter((v) => (v.position ?? 0) > 0)
          .sort((a, b) => (b.watchedAt ?? 0) - (a.watchedAt ?? 0))
          .slice(0, 12),
      )

      const selection = useSelection(
        () => videos.value,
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
      const playAll = computed(() => videos.value.map((v): Playable => ({ type: 'video', ...v })))

      return {
        playAll,
        selection,
        inProgress,
        shows,
        otherVideos,
        t,
        videos,
        loader,
        errorMessage,
      }
    },
  })
</script>

<style scoped lang="scss">
  h4 {
    margin: 1rem 1rem 0;
  }

  .show-card {
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    padding: 0.5rem;
    border-radius: var(--border-radius-large);

    &:hover,
    &:focus-visible {
      background: var(--color-background-hover);
    }
  }

  .show-poster {
    width: 100%;
    aspect-ratio: 16 / 9;
    object-fit: cover;
    border-radius: var(--border-radius-large);
    background: var(--color-background-dark);
  }

  .show-poster--empty {
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--color-text-maxcontrast);
  }

  .show-name {
    font-weight: bold;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  .show-count {
    color: var(--color-text-maxcontrast);
  }

  .video-gallery {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 1rem;
    padding: 1rem;
  }
</style>
