<template>
  <Page placeholder="album" :loader="loader" :error-message="errorMessage">
    <template #title> Albums </template>

    <AlbumListItem
      v-for="album in albums"
      :key="album.album + '|' + album.albumArtist"
      :album="album"
      @play="handlePlay" />

    <EmptyLibrary v-if="!albums.length" kind="music" />
  </Page>
</template>

<script lang="ts">
  import { t } from '@nextcloud/l10n'
  import { useLoader } from '@/composables/useLoader'
  import { defineComponent, ref } from 'vue'
  import { axios } from '@/axios'
  import type { Track, Album } from '@/models/media'

  import AlbumListItem from '@/components/media/AlbumListItem.vue'
  import Page from '@/components/Page.vue'
  import EmptyLibrary from '@/components/EmptyLibrary.vue'
  import playback, { trackToPlayable } from '@/composables/usePlayback'

  export default defineComponent({
    name: 'AlbumsView',
    components: { EmptyLibrary, AlbumListItem, Page },
    setup() {
      const albums = ref<Album[]>([])
      const { overwriteQueue } = playback

      const loader = useLoader(
        async () => {
          const res = await axios.get('/music/albums')
          albums.value = res.data.albums
        },
        { label: 'albums' },
      )
      const errorMessage = t('jukebox', 'Couldn’t load your albums')

      const handlePlay = (track: Track) => {
        for (const album of albums.value) {
          const index = album.tracks.findIndex((t) => t.id === track.id)
          if (index !== -1) {
            overwriteQueue(album.tracks.map(trackToPlayable), index)
            return
          }
        }
        console.warn('Track not found in albums:', track)
      }

      return {
        albums,
        loader,
        errorMessage,
        handlePlay,
      }
    },
  })
</script>

<style scoped lang="scss">
  /* Page component handles layout, no need for separate .albums-view styles */
</style>
