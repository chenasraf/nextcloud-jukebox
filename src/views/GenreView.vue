<template>
  <Page
    placeholder="detail"
    :loader="loader"
    :error-message="errorMessage"
    back-to="/genres"
    :back-label="backLabel">
    <template #title>{{ genre?.name || t('jukebox', 'Genre') }}</template>
    <template #title-actions>
      <PlayShuffleButtons :items="playAll" />
      <SortMenu v-if="genre?.tracks.length" :sort="sort" />
    </template>

    <div v-if="genre">
      <p class="summary">
        {{ n('jukebox', '%n track', '%n tracks', genre.tracks.length) }}
      </p>
      <SelectableItem
        v-for="track in tracks"
        :key="track.id"
        :selection="selection"
        :item-key="String(track.id)">
        <TrackListItem :media="track" media-type="track" @play="handlePlay(track)" />
      </SelectableItem>
    </div>
  </Page>
</template>

<script lang="ts">
  import PlayShuffleButtons from '@/components/PlayShuffleButtons.vue'
  import { useLoader } from '@/composables/useLoader'
  import { computed, defineComponent, ref } from 'vue'
  import { useRoute } from 'vue-router'
  import { n, t } from '@nextcloud/l10n'
  import { axios } from '@/axios'
  import type { GenreDetails, Track } from '@/models/media'

  import Page from '@/components/Page.vue'
  import TrackListItem from '@/components/media/TrackListItem.vue'
  import playback, { trackToPlayable } from '@/composables/usePlayback'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection } from '@/composables/useSelection'
  import { playlistAction, queueActions } from '@/utils/selectionActions'
  import SortMenu from '@/components/SortMenu.vue'
  import { useSort } from '@/composables/useSort'
  import { trackSortOptions } from '@/utils/trackSort'

  export default defineComponent({
    name: 'GenreView',
    components: { PlayShuffleButtons, SelectableItem, Page, TrackListItem, SortMenu },
    setup() {
      const route = useRoute()
      const genre = ref<GenreDetails | null>(null)
      const { overwriteQueue } = playback

      const loader = useLoader(
        async () => {
          const res = await axios.get(`/music/genres/${route.params.id as string}`)
          genre.value = res.data
        },
        { label: 'genre' },
      )
      const errorMessage = t('jukebox', 'Couldn’t load this genre')
      const backLabel = t('jukebox', 'Back to genres')

      const sort = useSort(
        'sort_genre',
        trackSortOptions(['artist', 'title', 'album', 'year-newest', 'year-oldest', 'added']),
      )
      const tracks = computed(() => sort.apply(genre.value?.tracks ?? []))

      const handlePlay = (track: Track) => {
        const index = tracks.value.findIndex((t) => t.id === track.id)
        if (index !== -1) {
          overwriteQueue(tracks.value.map(trackToPlayable), index)
        }
      }

      const selection = useSelection(
        () => tracks.value,
        (track: Track) => String(track.id),
      )
      registerSelection(
        selection,
        computed(() => [
          ...queueActions(trackToPlayable),
          playlistAction((track: Track) => ({ type: 'track' as const, id: track.id })),
        ]),
      )

      // Everything the page lists, in its order, for Play all and Shuffle all
      const playAll = computed(() => tracks.value.map(trackToPlayable))

      return {
        playAll,
        selection,
        genre,
        tracks,
        sort,
        loader,
        errorMessage,
        backLabel,
        handlePlay,
        n,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .summary {
    color: var(--color-text-maxcontrast);
    margin-bottom: 0.5rem;
  }
</style>
