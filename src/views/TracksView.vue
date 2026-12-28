<template>
  <Page :loader="loader" :error-message="errorMessage">
    <template #title> Tracks </template>

    <TrackListItem
      v-for="track in tracks"
      :key="track.id"
      :media="track"
      media-type="track"
      @play="handlePlay" />
  </Page>
</template>

<script lang="ts">
  import { t } from '@nextcloud/l10n'
  import { useLoader } from '@/composables/useLoader'
  import { defineComponent, ref } from 'vue'
  import { axios } from '@/axios'
  import { type Track } from '@/models/media'

  import TrackListItem from '@/components/media/TrackListItem.vue'
  import Page from '@/components/Page.vue'
  import playback, { trackToPlayable } from '@/composables/usePlayback'

  export default defineComponent({
    name: 'TracksView',
    components: { TrackListItem, Page },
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

      return {
        tracks,
        loader,
        errorMessage,
        handlePlay,
      }
    },
  })
</script>
