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
    <template #title-actions>
      <PlayShuffleButtons :items="playAll" />
      <SortMenu v-if="artist?.tracks.length" :sort="sort" />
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
      <SelectableItem
        v-for="album in artist.albums"
        :key="`${album.albumArtist}|${album.album}`"
        :selection="albumSelection"
        :item-key="`${album.albumArtist}|${album.album}`"
        layout="card">
        <AlbumCardItem width="220px" :album="album" />
      </SelectableItem>
    </div>

    <div v-if="artist">
      <SelectableItem
        v-for="track in tracks"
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
  import { t } from '@nextcloud/l10n'
  import { useLoader } from '@/composables/useLoader'
  import { computed, defineComponent, ref } from 'vue'
  import { useRoute } from 'vue-router'
  import { axios } from '@/axios'
  import type { Album, Track, Artist } from '@/models/media'

  import Page from '@/components/Page.vue'
  import TrackListItem from '@/components/media/TrackListItem.vue'
  import AlbumCardItem from '@/components/media/AlbumCardItem.vue'
  import Music from '@icons/Music.vue'
  import playback, { trackToPlayable } from '@/composables/usePlayback'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection } from '@/composables/useSelection'
  import { pickActions, playlistAction, queueActions } from '@/utils/selectionActions'
  import SortMenu from '@/components/SortMenu.vue'
  import { useSort } from '@/composables/useSort'
  import { trackSortOptions } from '@/utils/trackSort'

  export default defineComponent({
    name: 'ArtistView',
    components: {
      PlayShuffleButtons,
      SelectableItem,
      Page,
      TrackListItem,
      AlbumCardItem,
      Music,
      SortMenu,
    },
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

      const sort = useSort(
        'sort_artist',
        trackSortOptions(['album', 'title', 'year-newest', 'year-oldest', 'added']),
      )
      const tracks = computed(() => sort.apply(artist.value?.tracks ?? []))

      const handlePlay = (track: Track) => {
        const index = tracks.value.findIndex((t) => t.id === track.id)
        if (index !== -1) {
          overwriteQueue(tracks.value.map(trackToPlayable), index)
        }
      }

      const selection = useSelection(
        () => tracks.value,
        (track: Track) => String(track.id),
      )
      registerSelection(
        selection,
        computed(() => [
          ...queueActions(trackToPlayable),
          playlistAction((track: Track) => ({ type: 'track' as const, id: track.id })),
        ]),
      )

      // The artist's albums, each as its songs
      const albumSelection = useSelection(
        () => artist.value?.albums ?? [],
        (album: Album) => `${album.albumArtist}|${album.album}`,
      )
      registerSelection(
        albumSelection,
        computed(() =>
          pickActions((album: Album) => ({
            type: 'album',
            id: `${album.albumArtist}|${album.album}`,
          })),
        ),
      )

      // Everything the page lists, in its order, for Play all and Shuffle all
      const playAll = computed(() => tracks.value.map(trackToPlayable))

      return {
        playAll,
        selection,
        albumSelection,
        artist,
        tracks,
        sort,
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
