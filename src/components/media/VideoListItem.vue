<template>
  <NcListItem
    :active="isActive"
    :name="video.title || 'Untitled'"
    @click.prevent="onPlay"
    :bold="false">
    <template #icon>
      <MediaCover
        :src="video.thumbnail || null"
        :state="playState"
        hover-play
        :icon="Filmstrip"
        :badge="showType ? Filmstrip : null"
        :badge-label="t('jukebox', 'Video')" />
    </template>

    <template #subname>
      <span v-if="video.year || video.genre">
        <span v-if="video.year">{{ video.year }}</span>
        <span v-if="video.year && video.genre"> • </span>
        <span v-if="video.genre">{{ video.genre }}</span>
      </span>
      <span v-else-if="video.duration">{{ formatDuration(video.duration) }}</span>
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
        @click.stop="addToPlaylist([{ type: 'video', id: video.id }])">
        <template #icon>
          <PlaylistStar :size="20" />
        </template>

        {{ t('jukebox', 'Add to playlist…') }}
      </NcActionButton>

      <NcActionLink v-if="filesUrl(video.path)" :href="filesUrl(video.path) ?? undefined">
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
  import { type Video } from '@/models/media'
  import playback from '@/composables/usePlayback'
  import { playStateOf } from '@/composables/useNowPlaying'

  import NcListItem from '@nextcloud/vue/components/NcListItem'
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'

  import Filmstrip from '@icons/Filmstrip.vue'
  import MediaCover from '@/components/media/MediaCover.vue'
  import Play from '@icons/Play.vue'
  import SkipNext from '@icons/SkipNext.vue'
  import PlaylistPlus from '@icons/PlaylistPlus.vue'

  export default defineComponent({
    name: 'VideoListItem',
    props: {
      /** Badge the cover with the kind of item, for lists that mix kinds */
      showType: { type: Boolean, default: false },
      video: {
        type: Object as PropType<Video>,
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
      NcActionLink,
      FolderOpenOutline,
      PlaylistStar,
      NcActionButton,
      NcListItem,
      MediaCover,
      Play,
      SkipNext,
      PlaylistPlus,
    },
    emits: ['play'],
    setup(props, { emit }) {
      const { currentMedia, addToQueue, addAsNext } = playback

      const playState = computed(() => playStateOf({ type: 'video', id: props.video.id }))
      const isActive = computed(() => playState.value !== null)

      const onPlay = () => emit('play', props.video)
      const onPlayNext = () => addAsNext({ type: 'video', ...props.video })
      const onAddToQueue = () => addToQueue({ type: 'video', ...props.video })

      const formatDuration = (seconds: number): string => {
        const hours = Math.floor(seconds / 3600)
        const minutes = Math.floor((seconds % 3600) / 60)
        const secs = seconds % 60

        if (hours > 0) {
          return `${hours}:${minutes.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`
        }
        return `${minutes}:${secs.toString().padStart(2, '0')}`
      }

      return {
        Filmstrip: markRaw(Filmstrip),
        addToPlaylist: useAddToPlaylist().addToPlaylist,
        filesUrl,

        t,
        isActive,
        playState,
        onPlay,
        onPlayNext,
        onAddToQueue,
        formatDuration,
      }
    },
  })
</script>
