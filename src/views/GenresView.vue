<template>
  <Page :loading="isLoading">
    <template #title>{{ t('jukebox', 'Genres') }}</template>

    <GenreListItem v-for="genre in genres" :key="genre.name" :genre="genre" @select="openGenre" />

    <p v-if="!isLoading && !genres.length" class="empty-state">
      {{ t('jukebox', 'No genres yet. Genres come from the tags of your music files.') }}
    </p>
  </Page>
</template>

<script lang="ts">
  import { defineComponent, onMounted, ref } from 'vue'
  import { useRouter } from 'vue-router'
  import { t } from '@nextcloud/l10n'
  import { axios } from '@/axios'
  import type { Genre } from '@/models/media'
  import { getGenrePath } from '@/utils/routing'

  import GenreListItem from '@/components/media/GenreListItem.vue'
  import Page from '@/components/Page.vue'

  export default defineComponent({
    name: 'GenresView',
    components: { GenreListItem, Page },
    setup() {
      const router = useRouter()
      const genres = ref<Genre[]>([])
      const isLoading = ref(true)

      onMounted(async () => {
        try {
          const res = await axios.get('/music/genres')
          genres.value = res.data.genres
        } catch (err) {
          console.error('Failed to load genres:', err)
        } finally {
          isLoading.value = false
        }
      })

      const openGenre = (genre: Genre) => {
        router.push(getGenrePath(genre.name))
      }

      return { genres, isLoading, openGenre, t }
    },
  })
</script>

<style scoped lang="scss">
  .empty-state {
    color: var(--color-text-maxcontrast);
    padding: 1rem;
  }
</style>
