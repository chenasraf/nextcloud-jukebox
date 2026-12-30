<template>
  <NcListItem
    :class="{ 'episode--played': episode.played }"
    :active="isActive"
    :name="episode.title || 'Untitled Episode'"
    @click.prevent="onPlay"
    :bold="false">
    <template #icon>
      <span class="cover-wrap">
        <MediaCover
          :src="episode.image || null"
          :state="pending ? null : playState"
          :hover-play="!pending"
          :icon="Podcast"
          :badge="showType ? Podcast : null"
          :badge-label="t('jukebox', 'Podcast episode')" />
        <span v-if="pending" class="pending-overlay" :title="t('jukebox', 'Updating…')">
          <NcLoadingIcon :size="20" appearance="light" />
        </span>
      </span>
      <RowProgress
        v-if="progress !== null && !pending"
        :value="progress"
        :label="t('jukebox', 'Listened')" />
    </template>

    <template #subname>
      <span v-if="episode.played" class="played-badge">
        <Check :size="14" />
        {{ t('jukebox', 'Played') }} ·
      </span>
      <span v-if="downloading" class="played-badge">
        <NcLoadingIcon :size="14" />
        {{ t('jukebox', 'Downloading…') }} ·
      </span>
      <span v-else-if="episode.downloaded" class="played-badge">
        <Download :size="14" />
        {{ t('jukebox', 'Downloaded') }} ·
      </span>
      <template v-if="timeLeft">{{ t('jukebox', '{time} left', { time: timeLeft }) }} · </template>
      {{ durationFormatted }} — {{ pubDateFormatted }}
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
        @click.stop="addToPlaylist([{ type: 'podcast', id: episode.id }])">
        <template #icon>
          <PlaylistStar :size="20" />
        </template>

        {{ t('jukebox', 'Add to playlist…') }}
      </NcActionButton>

      <NcActionButton close-after-click @click.stop="detailsOpen = true">
        <template #icon><TextBoxOutline :size="20" /></template>
        {{ t('jukebox', 'Show notes and chapters') }}
      </NcActionButton>

      <template v-if="markable">
        <NcActionButton
          v-if="!episode.played"
          :disabled="pending"
          close-after-click
          @click.stop="mark(true, false)">
          <template #icon><Check :size="20" /></template>
          {{ t('jukebox', 'Mark as played') }}
        </NcActionButton>
        <NcActionButton :disabled="pending" close-after-click @click.stop="mark(true, true)">
          <template #icon><CheckAll :size="20" /></template>
          {{ t('jukebox', 'Mark as played up to here') }}
        </NcActionButton>
        <NcActionButton
          v-if="started"
          :disabled="pending"
          close-after-click
          @click.stop="mark(false, false)">
          <template #icon><Undo :size="20" /></template>
          {{ t('jukebox', 'Mark as unplayed') }}
        </NcActionButton>
        <NcActionButton
          v-if="!episode.downloaded"
          :disabled="downloading"
          close-after-click
          @click.stop="$emit('download', episode, true)">
          <template #icon><DownloadOutline :size="20" /></template>
          {{ t('jukebox', 'Download') }}
        </NcActionButton>
        <NcActionButton v-else close-after-click @click.stop="$emit('download', episode, false)">
          <template #icon><DownloadOffOutline :size="20" /></template>
          {{ t('jukebox', 'Remove download') }}
        </NcActionButton>
      </template>

      <slot name="actions-end" />
    </template>
  </NcListItem>
  <EpisodeDetailsDialog v-if="detailsOpen" :episode="episode" @close="detailsOpen = false" />
</template>

<script lang="ts">
  import PlaylistStar from '@icons/PlaylistStar.vue'
  import { useAddToPlaylist } from '@/composables/useAddToPlaylist'
  import { defineComponent, computed, markRaw, ref, type PropType } from 'vue'
  import { t } from '@nextcloud/l10n'
  import { type PodcastEpisode } from '@/models/media'
  import playback, { podcastEpisodeToPlayable } from '@/composables/usePlayback'
  import { liveElapsed, playStateOf } from '@/composables/useNowPlaying'
  import RowProgress from '@/components/media/RowProgress.vue'
  import { formatDuration, formatDate } from '@/utils/time'

  import NcListItem from '@nextcloud/vue/components/NcListItem'
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import { usePendingEpisodes } from '@/composables/usePendingEpisodes'
  import EpisodeDetailsDialog from '@/components/media/EpisodeDetailsDialog.vue'
  import TextBoxOutline from '@icons/TextBoxOutline.vue'
  import Download from '@icons/Download.vue'
  import DownloadOutline from '@icons/DownloadOutline.vue'
  import DownloadOffOutline from '@icons/DownloadOffOutline.vue'

  import Podcast from '@icons/Podcast.vue'
  import MediaCover from '@/components/media/MediaCover.vue'
  import Play from '@icons/Play.vue'
  import SkipNext from '@icons/SkipNext.vue'
  import PlaylistPlus from '@icons/PlaylistPlus.vue'
  import Check from '@icons/Check.vue'
  import CheckAll from '@icons/CheckAll.vue'
  import Undo from '@icons/Undo.vue'

  export default defineComponent({
    name: 'PodcastEpisodeListItem',
    props: {
      /** Badge the cover with the kind of item, for lists that mix kinds */
      showType: { type: Boolean, default: false },
      episode: {
        type: Object as PropType<PodcastEpisode>,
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
      /** The episode is being downloaded */
      downloading: { type: Boolean, default: false },
      /** Offer the played / unplayed and download actions; the parent handles `mark` and `download` */
      markable: {
        type: Boolean,
        default: false,
      },
    },
    components: {
      PlaylistStar,
      NcListItem,
      NcActionButton,
      MediaCover,
      Play,
      SkipNext,
      PlaylistPlus,
      Check,
      CheckAll,
      Undo,
      NcLoadingIcon,
      EpisodeDetailsDialog,
      RowProgress,
      TextBoxOutline,
      Download,
      DownloadOutline,
      DownloadOffOutline,
    },
    emits: {
      download: (_episode: PodcastEpisode, _keep: boolean) => true,
      play: (_episode: PodcastEpisode) => true,
      mark: (_episode: PodcastEpisode, _played: boolean, _upToHere: boolean) => true,
    },
    setup(props, { emit }) {
      const { currentMedia, addToQueue, addAsNext } = playback

      const playState = computed(() => playStateOf({ type: 'podcast', id: props.episode.id }))
      const isActive = computed(() => playState.value !== null)
      // While it plays, how far in it is moves with the player
      const elapsed = computed(
        () => liveElapsed({ type: 'podcast', id: props.episode.id }) ?? props.episode.position,
      )

      const durationFormatted = computed(() => {
        if (!props.episode.duration) return 'No duration'
        return formatDuration(props.episode.duration)
      })
      const pubDateFormatted = computed(() => {
        if (!props.episode.pub_date) return 'Unknown date'
        return formatDate(props.episode.pub_date)
      })

      const onPlay = () => emit('play', props.episode)
      const detailsOpen = ref(false)
      const onPlayNext = () => addAsNext(podcastEpisodeToPlayable(props.episode))
      const onAddToQueue = () => addToQueue(podcastEpisodeToPlayable(props.episode))
      const { isPending } = usePendingEpisodes()
      const pending = computed(() => isPending(props.episode.id))
      const mark = (played: boolean, upToHere: boolean) =>
        emit('mark', props.episode, played, upToHere)
      // Partway through counts too: marking it unplayed is the way to start it
      // over and take it out of Continue listening
      const started = computed(() => props.episode.played || (elapsed.value ?? 0) > 0)
      // How far the latest play got, for an episode started and not finished
      const progress = computed(() => {
        const { duration, played } = props.episode
        const position = elapsed.value
        // Played and playing again: the bar follows the replay
        if ((played && !isActive.value) || !position || !duration) return null
        return Math.min(1, position / duration)
      })

      const timeLeft = computed(() => {
        const { duration } = props.episode
        const position = elapsed.value
        return progress.value !== null && duration && position
          ? formatDuration(Math.max(0, duration - position))
          : null
      })

      return {
        progress,
        timeLeft,
        pending,
        started,
        addToPlaylist: useAddToPlaylist().addToPlaylist,
        detailsOpen,
        isActive,
        playState,
        durationFormatted,
        pubDateFormatted,
        onPlay,
        onPlayNext,
        onAddToQueue,
        mark,
        Podcast: markRaw(Podcast),
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .cover-wrap {
    position: relative;
    display: flex;
  }

  // Dark enough to show the spinner on any artwork, or on the placeholder icon
  .pending-overlay {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 4px;
    background: rgba(0, 0, 0, 0.55);
  }

  .episode--played {
    opacity: 0.6;
  }

  .played-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
  }
</style>
