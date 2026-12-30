<template>
  <Page placeholder="row" :loader="loader" :error-message="errorMessage">
    <template #title> Tracks </template>
    <template #title-actions>
      <PlayShuffleButtons :items="playAll" />
      <ScanButton kind="music" :loader="loader" />
    </template>

    <SelectableItem
      v-for="track in tracks"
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

  export default defineComponent({
    name: 'TracksView',
    components: {
      ScanButton,
      PlayShuffleButtons,
      EmptyLibrary,
      TrackListItem,
      Page,
      SelectableItem,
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

      const handlePlay = (track: Track) => {
        const index = tracks.value.findIndex((t) => t.id === track.id)
        if (index !== -1) {
          overwriteQueue(tracks.value.map(trackToPlayable), index)
        }
      }

      const selection = useSelection(
        () => tracks.value,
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
      const playAll = computed(() => tracks.value.map(trackToPlayable))

      return {
        playAll,
        selection,
        tracks,
        loader,
        errorMessage,
        handlePlay,
      }
    },
  })
</script>
