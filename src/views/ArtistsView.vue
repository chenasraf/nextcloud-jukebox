<template>
  <Page placeholder="row" :loader="loader" :error-message="errorMessage">
    <template #title> Artists </template>

    <ArtistListItem
      v-for="artist in artists"
      :key="artist.name"
      :artist="artist"
      @select="openArtistPage" />

    <EmptyLibrary v-if="!artists.length" kind="music" />
  </Page>
</template>

<script lang="ts">
  import { t } from '@nextcloud/l10n'
  import { useLoader } from '@/composables/useLoader'
  import { defineComponent, ref } from 'vue'
  import { axios } from '@/axios'
  import { useRouter } from 'vue-router'
  import type { Track, Artist } from '@/models/media'
  import { getArtistPath } from '@/utils/routing'

  import ArtistListItem from '@/components/media/ArtistListItem.vue'
  import Page from '@/components/Page.vue'
  import EmptyLibrary from '@/components/EmptyLibrary.vue'
  import playback, { trackToPlayable } from '@/composables/usePlayback'

  export default defineComponent({
    name: 'ArtistsView',
    components: { EmptyLibrary, ArtistListItem, Page },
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

      return {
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
