<template>
  <Page
    placeholder="detail"
    :loader="loader"
    :error-message="errorMessage"
    back-to="/artists"
    :back-label="backLabel">
    <template #title>
      {{ artist?.name || 'Artist' }}
    </template>

    <div v-if="artist" class="artist-info">
      <img v-if="artist.cover" :src="artist.cover" alt="Artist Cover" class="cover" />
      <Music v-else :size="100" />
      <div class="meta">
        <h2>{{ artist.name }}</h2>
        <div class="details">
          <p v-if="artist.genre">Genre: {{ artist.genre }}</p>
        </div>
      </div>
    </div>

    <div v-if="artist?.albums?.length" class="album-list">
      <AlbumCardItem
        v-for="album in artist.albums"
        :key="`${album.albumArtist}|${album.album}`"
        width="220px"
        :album="album" />
    </div>

    <div v-if="artist">
      <SelectableItem
        v-for="track in artist.tracks"
        :key="track.id"
        :selection="selection"
        :item-key="String(track.id)">
        <TrackListItem :media="track" media-type="track" @play="handlePlay(track)" />
      </SelectableItem>
    </div>
  </Page>
</template>

<script lang="ts">
  import { t } from '@nextcloud/l10n'
  import { useLoader } from '@/composables/useLoader'
  import { computed, defineComponent, ref } from 'vue'
  import { useRoute } from 'vue-router'
  import { axios } from '@/axios'
  import type { Track, Artist } from '@/models/media'

  import Page from '@/components/Page.vue'
  import TrackListItem from '@/components/media/TrackListItem.vue'
  import AlbumCardItem from '@/components/media/AlbumCardItem.vue'
  import Music from '@icons/Music.vue'
  import playback, { trackToPlayable } from '@/composables/usePlayback'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection } from '@/composables/useSelection'
  import { playlistAction, queueActions } from '@/utils/selectionActions'

  export default defineComponent({
    name: 'ArtistView',
    components: { SelectableItem, Page, TrackListItem, AlbumCardItem, Music },
    setup() {
      const route = useRoute()
      const artist = ref<Artist | null>(null)
      const { overwriteQueue } = playback

      const loader = useLoader(
        async () => {
          const id = decodeURIComponent(route.params.id as string)
          const res = await axios.get(`/music/artists/${id}`)
          artist.value = res.data
        },
        { label: 'artist' },
      )
      const errorMessage = t('jukebox', 'Couldn’t load this artist')
      const backLabel = t('jukebox', 'Back to artists')

      const handlePlay = (track: Track) => {
        if (artist.value) {
          const index = artist.value.tracks.findIndex((t) => t.id === track.id)
          if (index !== -1) {
            overwriteQueue(artist.value.tracks.map(trackToPlayable), index)
          }
        }
      }

      const selection = useSelection(
        () => artist.value?.tracks ?? [],
        (track: Track) => String(track.id),
      )
      registerSelection(
        selection,
        computed(() => [
          ...queueActions(trackToPlayable),
          playlistAction((track: Track) => ({ type: 'track' as const, id: track.id })),
        ]),
      )

      return {
        selection,
        artist,
        loader,
        errorMessage,
        backLabel,
        handlePlay,
      }
    },
  })
</script>

<style scoped lang="scss">
  .artist-info {
    display: flex;
    align-items: center;
    margin-bottom: 1em;

    .cover {
      width: 100px;
      height: 100px;
      object-fit: cover;
      margin-right: 1em;
    }

    .meta {
      h2 {
        margin: 0;
        font-size: 1.5em;
      }

      .details {
        display: flex;

        p {
          padding: 0 0.5em;

          &:not(:last-child) {
            border-right: 1px solid currentcolor;
          }

          &:first-child {
            padding-left: 0;
          }
        }
      }
    }
  }

  .album-list {
    display: flex;
    flex-wrap: wrap;
    gap: 1rem;
    margin-bottom: 1em;
  }
</style>
