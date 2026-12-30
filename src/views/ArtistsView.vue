<template>
  <Page placeholder="row" :loader="loader" :error-message="errorMessage">
    <template #title> Artists </template>
    <template #title-actions><ScanButton kind="music" :loader="loader" /></template>

    <SelectableItem
      v-for="artist in artists"
      :key="artist.name"
      :selection="selection"
      :item-key="artist.name">
      <ArtistListItem :artist="artist" @select="openArtistPage" />
    </SelectableItem>

    <EmptyLibrary v-if="!artists.length" kind="music" />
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
  import { useRouter } from 'vue-router'
  import type { Track, Artist } from '@/models/media'
  import { getArtistPath } from '@/utils/routing'

  import ArtistListItem from '@/components/media/ArtistListItem.vue'
  import Page from '@/components/Page.vue'
  import ScanButton from '@/components/ScanButton.vue'
  import EmptyLibrary from '@/components/EmptyLibrary.vue'
  import playback, { trackToPlayable } from '@/composables/usePlayback'

  export default defineComponent({
    name: 'ArtistsView',
    components: { ScanButton, SelectableItem, EmptyLibrary, ArtistListItem, Page },
    setup() {
      const router = useRouter()
      const artists = ref<Artist[]>([])
      const { overwriteQueue } = playback

      const loader = useLoader(
        async () => {
          const res = await axios.get('/music/artists')
          artists.value = res.data.artists
        },
        { label: 'artists' },
      )
      const errorMessage = t('jukebox', 'Couldn’t load your artists')

      const handlePlay = (track: Track) => {
        for (const artist of artists.value) {
          const index = artist.tracks.findIndex((t) => t.id === track.id)
          if (index !== -1) {
            overwriteQueue(artist.tracks.map(trackToPlayable), index)
            return
          }
        }
        console.warn('Track not found in artist list:', track)
      }

      const openArtistPage = (artist: Artist) => {
        router.push(getArtistPath(artist.name))
      }

      const selection = useSelection(
        () => artists.value,
        (artist: Artist) => artist.name,
      )
      registerSelection(
        selection,
        computed(() => pickActions((artist: Artist) => ({ type: 'artist', id: artist.name }))),
      )

      return {
        selection,
        artists,
        loader,
        errorMessage,
        handlePlay,
        openArtistPage,
      }
    },
  })
</script>

<style scoped lang="scss">
  /* Page handles layout */
</style>
