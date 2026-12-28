<template>
  <Page :loading="isLoading">
    <template #title>{{ genre?.name || t('jukebox', 'Genre') }}</template>

    <div v-if="genre">
      <p class="summary">
        {{ n('jukebox', '%n track', '%n tracks', genre.tracks.length) }}
      </p>
      <TrackListItem
        v-for="track in genre.tracks"
        :key="track.id"
        :media="track"
        media-type="track"
        @play="handlePlay(track)" />
    </div>
  </Page>
</template>

<script lang="ts">
  import { defineComponent, onMounted, ref } from 'vue'
  import { useRoute } from 'vue-router'
  import { n, t } from '@nextcloud/l10n'
  import { axios } from '@/axios'
  import type { GenreDetails, Track } from '@/models/media'

  import Page from '@/components/Page.vue'
  import TrackListItem from '@/components/media/TrackListItem.vue'
  import playback, { trackToPlayable } from '@/composables/usePlayback'

  export default defineComponent({
    name: 'GenreView',
    components: { Page, TrackListItem },
    setup() {
      const route = useRoute()
      const genre = ref<GenreDetails | null>(null)
      const isLoading = ref(true)
      const { overwriteQueue } = playback

      onMounted(async () => {
        try {
          const res = await axios.get(`/music/genres/${route.params.id as string}`)
          genre.value = res.data
        } catch (err) {
          console.error('Failed to load genre:', err)
        } finally {
          isLoading.value = false
        }
      })

      const handlePlay = (track: Track) => {
        if (!genre.value) {
          return
        }
        const index = genre.value.tracks.findIndex((t) => t.id === track.id)
        if (index !== -1) {
          overwriteQueue(genre.value.tracks.map(trackToPlayable), index)
        }
      }

      return { genre, isLoading, handlePlay, n, t }
    },
  })
</script>

<style scoped lang="scss">
  .summary {
    color: var(--color-text-maxcontrast);
    margin-bottom: 0.5rem;
  }
</style>
