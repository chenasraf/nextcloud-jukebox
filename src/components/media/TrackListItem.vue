<template>
  <NcListItem
    :active="isActive"
    :name="media.title || 'Untitled'"
    @click.prevent="onPlay"
    :bold="false">
    <template #icon>
      <MediaCover
        :src="media.albumArt || null"
        :state="playState"
        hover-play
        :icon="Music"
        :badge="showType ? Music : null"
        :badge-label="t('jukebox', 'Song')" />
    </template>

    <template #subname>
      {{ media.artist || 'Unknown Artist' }} - {{ media.album || 'Unknown Album' }}
    </template>

    <template #actions>
      <slot name="actions-start" />

      <NcActionButton v-if="!disablePlay" @click.stop="onPlay">
        <template #icon>
          <Play :size="20" />
        </template>
        Play
      </NcActionButton>

      <NcActionButton v-if="!disablePlayNext" @click.stop="onPlayNext">
        <template #icon>
          <SkipNext :size="20" />
        </template>
        Play Next
      </NcActionButton>

      <NcActionButton v-if="!disableAddToQueue" @click.stop="onAddToQueue">
        <template #icon>
          <PlaylistPlus :size="20" />
        </template>
        Add to Queue
      </NcActionButton>

      <NcActionButton
        close-after-click
        @click.stop="addToPlaylist([{ type: 'track', id: media.id }])">
        <template #icon>
          <PlaylistStar :size="20" />
        </template>

        {{ t('jukebox', 'Add to playlist…') }}
      </NcActionButton>

      <NcActionLink v-if="filesUrl(media.path)" :href="filesUrl(media.path) ?? undefined">
        <template #icon>
          <FolderOpenOutline :size="20" />
        </template>

        {{ t('jukebox', 'Open in Files') }}
      </NcActionLink>

      <slot name="actions-end" />
    </template>
  </NcListItem>
</template>

<script lang="ts">
  import NcActionLink from '@nextcloud/vue/components/NcActionLink'
  import FolderOpenOutline from '@icons/FolderOpenOutline.vue'
  import { filesUrl } from '@/utils/files'
  import { t } from '@nextcloud/l10n'
  import PlaylistStar from '@icons/PlaylistStar.vue'
  import { useAddToPlaylist } from '@/composables/useAddToPlaylist'
  import { defineComponent, computed, markRaw, type PropType } from 'vue'
  import { type Track } from '@/models/media'
  import playback, { trackToPlayable } from '@/composables/usePlayback'
  import { playStateOf } from '@/composables/useNowPlaying'

  import NcListItem from '@nextcloud/vue/components/NcListItem'
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'

  import Music from '@icons/Music.vue'
  import MediaCover from '@/components/media/MediaCover.vue'
  import Play from '@icons/Play.vue'
  import SkipNext from '@icons/SkipNext.vue'
  import PlaylistPlus from '@icons/PlaylistPlus.vue'

  export default defineComponent({
    name: 'TrackListItem',
    props: {
      /** Badge the cover with the kind of item, for lists that mix kinds */
      showType: { type: Boolean, default: false },
      media: {
        type: Object as PropType<Track>,
        required: true,
      },
      mediaType: {
        type: String,
        required: true,
      },
      disablePlay: {
        type: Boolean,
        default: false,
      },
      disablePlayNext: {
        type: Boolean,
        default: false,
      },
      disableAddToQueue: {
        type: Boolean,
        default: false,
      },
    },
    components: {
      MediaCover,
      NcActionLink,
      FolderOpenOutline,
      PlaylistStar,
      NcActionButton,
      NcListItem,
      Music,
      Play,
      SkipNext,
      PlaylistPlus,
    },
    emits: ['play'],
    setup(props, { emit }) {
      const { currentMedia, addToQueue, addAsNext } = playback

      const playState = computed(() => playStateOf(trackToPlayable(props.media)))
      const isActive = computed(() => playState.value !== null)

      const onPlay = () => emit('play', props.media)
      const onPlayNext = () => addAsNext(trackToPlayable(props.media))
      const onAddToQueue = () => addToQueue(trackToPlayable(props.media))

      return {
        Music: markRaw(Music),
        addToPlaylist: useAddToPlaylist().addToPlaylist,
        filesUrl,

        t,
        isActive,
        playState,
        onPlay,
        onPlayNext,
        onAddToQueue,
      }
    },
  })
</script>
