<template>
  <Page placeholder="row" :loader="loader" :error-message="errorMessage">
    <template #title>{{ t('jukebox', 'Genres') }}</template>
    <template #title-actions><ScanButton kind="music" :loader="loader" /></template>

    <SelectableItem
      v-for="genre in genres"
      :key="genre.name"
      :selection="selection"
      :item-key="genre.name">
      <GenreListItem :genre="genre" @select="openGenre" />
    </SelectableItem>

    <EmptyLibrary v-if="!genres.length" kind="genres" />
  </Page>
</template>

<script lang="ts">
  import { useLoader } from '@/composables/useLoader'
  import { computed, defineComponent, ref } from 'vue'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection } from '@/composables/useSelection'
  import { pickActions } from '@/utils/selectionActions'
  import { useRouter } from 'vue-router'
  import { t } from '@nextcloud/l10n'
  import { axios } from '@/axios'
  import type { Genre } from '@/models/media'
  import { getGenrePath } from '@/utils/routing'

  import GenreListItem from '@/components/media/GenreListItem.vue'
  import Page from '@/components/Page.vue'
  import ScanButton from '@/components/ScanButton.vue'
  import EmptyLibrary from '@/components/EmptyLibrary.vue'

  export default defineComponent({
    name: 'GenresView',
    components: { ScanButton, SelectableItem, EmptyLibrary, GenreListItem, Page },
    setup() {
      const router = useRouter()
      const genres = ref<Genre[]>([])

      const loader = useLoader(
        async () => {
          const res = await axios.get('/music/genres')
          genres.value = res.data.genres
        },
        { label: 'genres' },
      )
      const errorMessage = t('jukebox', 'Couldn’t load your genres')

      const openGenre = (genre: Genre) => {
        router.push(getGenrePath(genre.name))
      }

      const selection = useSelection(
        () => genres.value,
        (genre: Genre) => genre.name,
      )
      registerSelection(
        selection,
        computed(() => pickActions((genre: Genre) => ({ type: 'genre', id: genre.name }))),
      )

      return {
        selection,
        genres,
        loader,
        errorMessage,
        openGenre,
        t,
      }
    },
  })
</script>
