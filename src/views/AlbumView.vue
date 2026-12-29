<template>
  <Page
    placeholder="detail"
    :loader="loader"
    :error-message="errorMessage"
    back-to="/albums"
    :back-label="backLabel">
    <template #title> Album </template>
    <template #title-actions><PlayShuffleButtons :items="playAll" /></template>

    <div v-if="album" class="album-info">
      <img v-if="album.cover" :src="album.cover" alt="Album Cover" class="cover" />
      <Music v-else :size="100" />
      <div class="meta">
        <h2>{{ album.album }}</h2>
        <a href="#" class="artist" @click.prevent="goToArtist(album.albumArtist)">
          {{ album.albumArtist }}
        </a>
        <div class="details">
          <p v-if="album.year">Released: {{ album.year }}</p>
          <p v-if="album.genre">Genre: {{ album.genre }}</p>
        </div>
        <NcButton v-if="albumFolder" variant="tertiary" :href="albumFolder">
          <template #icon><FolderOpenOutline :size="20" /></template>
          {{ t('jukebox', 'Open in Files') }}
        </NcButton>
      </div>
    </div>

    <div v-if="album">
      <section v-for="disc in discs" :key="disc.number" class="disc">
        <h3 v-if="discs.length > 1">
          {{ t('jukebox', 'Disc {number}', { number: disc.number }) }}
        </h3>
        <SelectableItem
          v-for="track in disc.tracks"
          :key="track.id"
          :selection="selection"
          :item-key="String(track.id)">
          <TrackListItem :media="track" media-type="track" @play="handlePlay(track)" />
        </SelectableItem>
      </section>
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
  import type { Album, Track } from '@/models/media'
  import { useGoToArtist } from '@/utils/routing'
  import { filesUrl } from '@/utils/files'
  import FolderOpenOutline from '@icons/FolderOpenOutline.vue'

  import Page from '@/components/Page.vue'
  import TrackListItem from '@/components/media/TrackListItem.vue'
  import Music from '@icons/Music.vue'
  import playback, { trackToPlayable } from '@/composables/usePlayback'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection } from '@/composables/useSelection'
  import { playlistAction, queueActions } from '@/utils/selectionActions'
  import NcButton from '@nextcloud/vue/components/NcButton'

  export default defineComponent({
    name: 'AlbumView',
    components: {
      PlayShuffleButtons,
      SelectableItem,
      Page,
      TrackListItem,
      Music,
      NcButton,
      FolderOpenOutline,
    },
    setup() {
      const route = useRoute()
      const album = ref<Album | null>(null)
      const { overwriteQueue } = playback

      const loader = useLoader(
        async () => {
          const artistId = decodeURIComponent(route.params.artist as string)
          const albumId = decodeURIComponent(route.params.album as string)
          const res = await axios.get(`/music/albums/${artistId}/${albumId}`)
          album.value = res.data
        },
        { label: 'album' },
      )
      const errorMessage = t('jukebox', 'Couldn’t load this album')
      const backLabel = t('jukebox', 'Back to albums')

      const handlePlay = (track: Track) => {
        if (album.value) {
          const index = album.value.tracks.findIndex((t) => t.id === track.id)
          if (index !== -1) {
            overwriteQueue(album.value.tracks.map(trackToPlayable), index)
          }
        }
      }

      // The server sends tracks in disc order; a set of several discs gets a heading per disc
      const discs = computed(() => {
        const groups: { number: number; tracks: Track[] }[] = []
        for (const track of album.value?.tracks ?? []) {
          const number = track.discNumber ?? 1
          const last = groups[groups.length - 1]
          if (last?.number === number) last.tracks.push(track)
          else groups.push({ number, tracks: [track] })
        }
        return groups
      })

      const goToArtist = useGoToArtist()
      // The folder of the album's first track; albums usually sit in one folder
      const albumFolder = computed(() => filesUrl(album.value?.tracks[0]?.path))

      const selection = useSelection(
        () => album.value?.tracks ?? [],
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
      const playAll = computed(() => (album.value?.tracks ?? []).map(trackToPlayable))

      return {
        playAll,
        selection,
        goToArtist,
        album,
        albumFolder,
        discs,
        loader,
        errorMessage,
        backLabel,
        handlePlay,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .disc h3 {
    margin: 1rem 0 0.25rem;
  }

  .album-info {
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

      > p {
        padding: 0.5em 0;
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
</style>
