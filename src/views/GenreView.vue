<template>
  <Page
    placeholder="detail"
    :loader="loader"
    :error-message="errorMessage"
    back-to="/genres"
    :back-label="backLabel">
    <template #title>{{ genre?.name || t('jukebox', 'Genre') }}</template>
    <template #title-actions><PlayShuffleButtons :items="playAll" /></template>

    <div v-if="genre">
      <p class="summary">
        {{ n('jukebox', '%n track', '%n tracks', genre.tracks.length) }}
      </p>
      <SelectableItem
        v-for="track in genre.tracks"
        :key="track.id"
        :selection="selection"
        :item-key="String(track.id)">
        <TrackListItem :media="track" media-type="track" @play="handlePlay(track)" />
      </SelectableItem>
    </div>
  </Page>
</template>

<script lang="ts">
  import PlayShuffleButtons from '@/components/PlayShuffleButtons.vue'
  import { useLoader } from '@/composables/useLoader'
  import { computed, defineComponent, ref } from 'vue'
  import { useRoute } from 'vue-router'
  import { n, t } from '@nextcloud/l10n'
  import { axios } from '@/axios'
  import type { GenreDetails, Track } from '@/models/media'

  import Page from '@/components/Page.vue'
  import TrackListItem from '@/components/media/TrackListItem.vue'
  import playback, { trackToPlayable } from '@/composables/usePlayback'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection } from '@/composables/useSelection'
  import { playlistAction, queueActions } from '@/utils/selectionActions'

  export default defineComponent({
    name: 'GenreView',
    components: { PlayShuffleButtons, SelectableItem, Page, TrackListItem },
    setup() {
      const route = useRoute()
      const genre = ref<GenreDetails | null>(null)
      const { overwriteQueue } = playback

      const loader = useLoader(
        async () => {
          const res = await axios.get(`/music/genres/${route.params.id as string}`)
          genre.value = res.data
        },
        { label: 'genre' },
      )
      const errorMessage = t('jukebox', 'Couldn’t load this genre')
      const backLabel = t('jukebox', 'Back to genres')

      const handlePlay = (track: Track) => {
        if (!genre.value) {
          return
        }
        const index = genre.value.tracks.findIndex((t) => t.id === track.id)
        if (index !== -1) {
          overwriteQueue(genre.value.tracks.map(trackToPlayable), index)
        }
      }

      const selection = useSelection(
        () => genre.value?.tracks ?? [],
        (track: Track) => String(track.id),
      )
      registerSelection(
        selection,
        computed(() => [
          ...queueActions(trackToPlayable),
          playlistAction((track: Track) => ({ type: 'track' as const, id: track.id })),
        ]),
      )

      // Everything the page lists, in its order, for Play all and Shuffle all
      const playAll = computed(() => (genre.value?.tracks ?? []).map(trackToPlayable))

      return {
        playAll,
        selection,
        genre,
        loader,
        errorMessage,
        backLabel,
        handlePlay,
        n,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .summary {
    color: var(--color-text-maxcontrast);
    margin-bottom: 0.5rem;
  }
</style>
