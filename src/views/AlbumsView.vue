<template>
  <Page placeholder="album" :loader="loader" :error-message="errorMessage">
    <template #title> Albums </template>
    <template #title-actions><ScanButton kind="music" :loader="loader" /></template>

    <SelectableItem
      v-for="album in albums"
      :key="album.album + '|' + album.albumArtist"
      :selection="selection"
      :item-key="album.albumArtist + '|' + album.album"
      layout="card"
      class="album-row">
      <AlbumListItem :album="album" @play="handlePlay" />
    </SelectableItem>

    <EmptyLibrary v-if="!albums.length" kind="music" />
  </Page>
</template>

<script lang="ts">
  import { t } from '@nextcloud/l10n'
  import { useLoader } from '@/composables/useLoader'
  import { computed, defineComponent, ref } from 'vue'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection } from '@/composables/useSelection'
  import { pickActions } from '@/utils/selectionActions'
  import { axios } from '@/axios'
  import type { Track, Album } from '@/models/media'

  import AlbumListItem from '@/components/media/AlbumListItem.vue'
  import Page from '@/components/Page.vue'
  import ScanButton from '@/components/ScanButton.vue'
  import EmptyLibrary from '@/components/EmptyLibrary.vue'
  import playback, { trackToPlayable } from '@/composables/usePlayback'

  export default defineComponent({
    name: 'AlbumsView',
    components: { ScanButton, SelectableItem, EmptyLibrary, AlbumListItem, Page },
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

      const selection = useSelection(
        () => albums.value,
        (album: Album) => album.albumArtist + '|' + album.album,
      )
      registerSelection(
        selection,
        computed(() =>
          pickActions((album: Album) => ({
            type: 'album',
            id: album.albumArtist + '|' + album.album,
          })),
        ),
      )

      return {
        selection,
        albums,
        loader,
        errorMessage,
        handlePlay,
      }
    },
  })
</script>

<style scoped lang="scss">
  // On the album cover's corner, which sits inside the row's padding
  .album-row {
    --select-box-start: 1.625rem;
    --select-box-top: 1.5rem;
  }

  /* Page component handles layout, no need for separate .albums-view styles */
</style>
