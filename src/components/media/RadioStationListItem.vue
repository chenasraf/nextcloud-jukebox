<template>
  <NcListItem
    :active="isActive"
    :name="station.name || 'Unnamed Station'"
    @click.prevent="onPlay"
    :bold="false">
    <template #icon>
      <MediaCover
        :src="station.favicon || null"
        :state="playState"
        hover-play
        :icon="RadioTower"
        :badge="showType ? RadioTower : null"
        :badge-label="t('jukebox', 'Radio station')" />
    </template>

    <template #subname>
      <span v-if="isActive && nowPlaying" class="now-playing">
        <MusicNote :size="14" />
        {{ nowPlaying }}
      </span>
      <template v-else>
        {{ codecInfo }}
        <span v-if="station.country"> — {{ station.country }}</span>
      </template>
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
        v-if="station.id != null"
        close-after-click
        @click.stop="addToPlaylist([{ type: 'radio', id: station.remoteUuid }])">
        <template #icon>
          <PlaylistStar :size="20" />
        </template>

        {{ t('jukebox', 'Add to playlist…') }}
      </NcActionButton>

      <slot name="actions-end" />
    </template>
  </NcListItem>
</template>

<script lang="ts">
  import { t } from '@nextcloud/l10n'
  import PlaylistStar from '@icons/PlaylistStar.vue'
  import { useAddToPlaylist } from '@/composables/useAddToPlaylist'
  import { defineComponent, computed, markRaw, type PropType } from 'vue'
  import { type RadioStation } from '@/models/media'
  import playback, { radioStationToPlayable } from '@/composables/usePlayback'
  import { playStateOf } from '@/composables/useNowPlaying'

  import NcListItem from '@nextcloud/vue/components/NcListItem'
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'

  import RadioTower from '@icons/RadioTower.vue'
  import MediaCover from '@/components/media/MediaCover.vue'
  import Play from '@icons/Play.vue'
  import SkipNext from '@icons/SkipNext.vue'
  import PlaylistPlus from '@icons/PlaylistPlus.vue'
  import MusicNote from '@icons/MusicNote.vue'
  import { useRadioNowPlaying } from '@/composables/useRadioNowPlaying'

  export default defineComponent({
    name: 'RadioStationListItem',
    props: {
      /** Badge the cover with the kind of item, for lists that mix kinds */
      showType: { type: Boolean, default: false },
      station: {
        type: Object as PropType<RadioStation>,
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
      PlaylistStar,
      MusicNote,
      NcListItem,
      NcActionButton,
      MediaCover,
      Play,
      SkipNext,
      PlaylistPlus,
    },
    emits: ['play'],
    setup(props, { emit }) {
      const { currentMedia, addToQueue, addAsNext } = playback

      const playState = computed(() => playStateOf(radioStationToPlayable(props.station)))
      const isActive = computed(() => playState.value !== null)
      const nowPlaying = useRadioNowPlaying().title

      const codecInfo = computed(() => {
        if (!props.station.codec && !props.station.bitrate) return 'Unknown format'
        return `${props.station.codec || 'Unknown codec'}${
          props.station.bitrate ? ` (${props.station.bitrate} kbps)` : ''
        }`
      })

      const onPlay = () => emit('play', props.station)
      const onPlayNext = () => addAsNext(radioStationToPlayable(props.station))
      const onAddToQueue = () => addToQueue(radioStationToPlayable(props.station))

      return {
        RadioTower: markRaw(RadioTower),
        addToPlaylist: useAddToPlaylist().addToPlaylist,

        t,
        nowPlaying,
        isActive,
        playState,
        codecInfo,
        onPlay,
        onPlayNext,
        onAddToQueue,
      }
    },
  })
</script>

<style scoped lang="scss">
  .now-playing {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
  }
</style>
