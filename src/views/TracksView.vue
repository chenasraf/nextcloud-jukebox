<template>
  <Page placeholder="row" :loader="loader" :error-message="errorMessage">
    <template #title> Tracks </template>
    <template #title-actions>
      <PlayShuffleButtons :items="playAll" />
      <SortMenu v-if="tracks.length" :sort="sort" />
      <ScanButton kind="music" :loader="loader" />
    </template>

    <SelectableItem
      v-for="track in sorted"
      :key="track.id"
      :selection="selection"
      :item-key="String(track.id)">
      <TrackListItem :media="track" media-type="track" @play="handlePlay" />
    </SelectableItem>

    <EmptyLibrary v-if="!tracks.length" kind="music" />
  </Page>
</template>

<script lang="ts">
  import PlayShuffleButtons from '@/components/PlayShuffleButtons.vue'
  import { t } from '@nextcloud/l10n'
  import { useLoader } from '@/composables/useLoader'
  import { computed, defineComponent, ref } from 'vue'
  import { axios } from '@/axios'
  import { type Track } from '@/models/media'

  import TrackListItem from '@/components/media/TrackListItem.vue'
  import Page from '@/components/Page.vue'
  import ScanButton from '@/components/ScanButton.vue'
  import EmptyLibrary from '@/components/EmptyLibrary.vue'
  import playback, { trackToPlayable } from '@/composables/usePlayback'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection } from '@/composables/useSelection'
  import { playlistAction, queueActions } from '@/utils/selectionActions'
  import SortMenu from '@/components/SortMenu.vue'
  import { useSort } from '@/composables/useSort'
  import { trackSortOptions } from '@/utils/trackSort'

  export default defineComponent({
    name: 'TracksView',
    components: {
      ScanButton,
      PlayShuffleButtons,
      EmptyLibrary,
      TrackListItem,
      Page,
      SelectableItem,
      SortMenu,
    },
    setup() {
      const tracks = ref<Track[]>([])
      const { overwriteQueue } = playback

      const loader = useLoader(
        async () => {
          const res = await axios.get('/music/tracks')
          tracks.value = res.data.tracks
        },
        { label: 'tracks' },
      )
      const errorMessage = t('jukebox', 'Couldn’t load your tracks')

      const sort = useSort(
        'sort_tracks',
        trackSortOptions(['artist', 'title', 'album', 'year-newest', 'year-oldest', 'added']),
      )
      const sorted = computed(() => sort.apply(tracks.value))

      const handlePlay = (track: Track) => {
        const index = sorted.value.findIndex((t) => t.id === track.id)
        if (index !== -1) {
          overwriteQueue(sorted.value.map(trackToPlayable), index)
        }
      }

      const selection = useSelection(
        () => sorted.value,
        (track) => String(track.id),
      )
      registerSelection(
        selection,
        computed(() => [
          ...queueActions(trackToPlayable),
          playlistAction((track: Track) => ({ type: 'track' as const, id: track.id })),
        ]),
      )

      // Everything the page lists, in its order, for Play all and Shuffle all
      const playAll = computed(() => sorted.value.map(trackToPlayable))

      return {
        playAll,
        selection,
        tracks,
        sorted,
        sort,
        loader,
        errorMessage,
        handlePlay,
      }
    },
  })
</script>
