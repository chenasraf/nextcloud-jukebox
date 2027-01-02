<template>
  <Page placeholder="album" :loader="loader" :error-message="errorMessage">
    <template #title> Albums </template>
    <template #title-actions>
      <SortMenu v-if="albums.length" :sort="sort" />
      <ScanButton kind="music" :loader="loader" />
    </template>

    <SelectableItem
      v-for="album in sorted"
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
  import SortMenu from '@/components/SortMenu.vue'
  import { useSort } from '@/composables/useSort'
  import { byNumber, byText, thenBy } from '@/utils/sorting'

  const byTitle = thenBy(
    byText((album: Album) => album.album),
    byText((album) => album.albumArtist),
  )
  const addedAt = (album: Album) => Math.max(0, ...album.tracks.map((track) => track.mtime))

  export default defineComponent({
    name: 'AlbumsView',
    components: { ScanButton, SelectableItem, EmptyLibrary, AlbumListItem, Page, SortMenu },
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

      const sort = useSort<Album>('sort_albums', [
        { value: 'title', label: t('jukebox', 'Title'), compare: byTitle },
        {
          value: 'artist',
          label: t('jukebox', 'Artist'),
          compare: thenBy(
            byText((album) => album.albumArtist),
            byNumber((album) => album.year),
            byTitle,
          ),
        },
        {
          value: 'year-newest',
          label: t('jukebox', 'Year, newest first'),
          compare: thenBy(
            byNumber((album) => album.year, true),
            byTitle,
          ),
        },
        {
          value: 'year-oldest',
          label: t('jukebox', 'Year, oldest first'),
          compare: thenBy(
            byNumber((album) => album.year),
            byTitle,
          ),
        },
        {
          value: 'added',
          label: t('jukebox', 'Recently added'),
          compare: thenBy(byNumber(addedAt, true), byTitle),
        },
      ])
      const sorted = computed(() => sort.apply(albums.value))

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
        () => sorted.value,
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
        sorted,
        sort,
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
