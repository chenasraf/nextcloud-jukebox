<template>
  <Page placeholder="row" :loader="loader" :error-message="errorMessage">
    <template #title> Artists </template>
    <template #title-actions>
      <SortMenu v-if="artists.length" :sort="sort" />
      <ScanButton kind="music" :loader="loader" />
    </template>

    <SelectableItem
      v-for="artist in sorted"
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
  import type { ArtistSummary } from '@/models/media'
  import { getArtistPath } from '@/utils/routing'

  import ArtistListItem from '@/components/media/ArtistListItem.vue'
  import Page from '@/components/Page.vue'
  import ScanButton from '@/components/ScanButton.vue'
  import EmptyLibrary from '@/components/EmptyLibrary.vue'
  import SortMenu from '@/components/SortMenu.vue'
  import { useSort } from '@/composables/useSort'
  import { byNumber, byText, thenBy } from '@/utils/sorting'

  const byName = byText((artist: ArtistSummary) => artist.name)

  export default defineComponent({
    name: 'ArtistsView',
    components: { ScanButton, SelectableItem, EmptyLibrary, ArtistListItem, Page, SortMenu },
    setup() {
      const router = useRouter()
      const artists = ref<ArtistSummary[]>([])

      const loader = useLoader(
        async () => {
          const res = await axios.get('/music/artists')
          artists.value = res.data.artists
        },
        { label: 'artists' },
      )
      const errorMessage = t('jukebox', 'Couldn’t load your artists')

      const sort = useSort<ArtistSummary>('sort_artists', [
        { value: 'name', label: t('jukebox', 'Name'), compare: byName },
        {
          value: 'tracks',
          label: t('jukebox', 'Most songs'),
          compare: thenBy(
            byNumber((artist) => artist.trackCount, true),
            byName,
          ),
        },
        {
          value: 'added',
          label: t('jukebox', 'Recently added'),
          compare: thenBy(
            byNumber((artist) => artist.added, true),
            byName,
          ),
        },
      ])
      const sorted = computed(() => sort.apply(artists.value))

      const openArtistPage = (artist: ArtistSummary) => {
        router.push(getArtistPath(artist.name))
      }

      const selection = useSelection(
        () => sorted.value,
        (artist: ArtistSummary) => artist.name,
      )
      registerSelection(
        selection,
        computed(() =>
          pickActions((artist: ArtistSummary) => ({ type: 'artist', id: artist.name })),
        ),
      )

      return {
        selection,
        artists,
        sorted,
        sort,
        loader,
        errorMessage,
        openArtistPage,
      }
    },
  })
</script>

<style scoped lang="scss">
  /* Page handles layout */
</style>
