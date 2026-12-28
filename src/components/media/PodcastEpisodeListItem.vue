<template>
  <NcListItem
    :class="{ 'episode--played': episode.played }"
    :active="isActive"
    :name="episode.title || 'Untitled Episode'"
    @click.prevent="onPlay"
    :bold="false">
    <template #icon>
      <img
        v-if="episode.image"
        :src="episode.image"
        alt="Podcast cover"
        class="cover"
        width="44"
        height="44" />
      <Podcast v-else :size="44" />
    </template>

    <template #subname>
      <span v-if="episode.played" class="played-badge">
        <Check :size="14" />
        {{ t('jukebox', 'Played') }} ·
      </span>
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

      <template v-if="markable">
        <NcActionButton v-if="!episode.played" close-after-click @click.stop="mark(true, false)">
          <template #icon><Check :size="20" /></template>
          {{ t('jukebox', 'Mark as played') }}
        </NcActionButton>
        <NcActionButton close-after-click @click.stop="mark(true, true)">
          <template #icon><CheckAll :size="20" /></template>
          {{ t('jukebox', 'Mark as played up to here') }}
        </NcActionButton>
        <NcActionButton v-if="episode.played" close-after-click @click.stop="mark(false, false)">
          <template #icon><Undo :size="20" /></template>
          {{ t('jukebox', 'Mark as unplayed') }}
        </NcActionButton>
      </template>

      <slot name="actions-end" />
    </template>
  </NcListItem>
</template>

<script lang="ts">
  import { defineComponent, computed, type PropType } from 'vue'
  import { t } from '@nextcloud/l10n'
  import { type PodcastEpisode } from '@/models/media'
  import playback, { podcastEpisodeToPlayable } from '@/composables/usePlayback'
  import { formatDuration, formatDate } from '@/utils/time'

  import NcListItem from '@nextcloud/vue/components/NcListItem'
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'

  import Podcast from '@icons/Podcast.vue'
  import Play from '@icons/Play.vue'
  import SkipNext from '@icons/SkipNext.vue'
  import PlaylistPlus from '@icons/PlaylistPlus.vue'
  import Check from '@icons/Check.vue'
  import CheckAll from '@icons/CheckAll.vue'
  import Undo from '@icons/Undo.vue'

  export default defineComponent({
    name: 'PodcastEpisodeListItem',
    props: {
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
      /** Offer the played / unplayed actions; the parent handles `mark` */
      markable: {
        type: Boolean,
        default: false,
      },
    },
    components: {
      NcListItem,
      NcActionButton,
      Podcast,
      Play,
      SkipNext,
      PlaylistPlus,
      Check,
      CheckAll,
      Undo,
    },
    emits: {
      play: (_episode: PodcastEpisode) => true,
      mark: (_episode: PodcastEpisode, _played: boolean, _upToHere: boolean) => true,
    },
    setup(props, { emit }) {
      const { currentMedia, addToQueue, addAsNext } = playback

      const isActive = computed(() => props.episode.id === currentMedia.value?.id)

      const durationFormatted = computed(() => {
        if (!props.episode.duration) return 'No duration'
        return formatDuration(props.episode.duration)
      })
      const pubDateFormatted = computed(() => {
        if (!props.episode.pub_date) return 'Unknown date'
        return formatDate(props.episode.pub_date)
      })

      const onPlay = () => emit('play', props.episode)
      const onPlayNext = () => addAsNext(podcastEpisodeToPlayable(props.episode))
      const onAddToQueue = () => addToQueue(podcastEpisodeToPlayable(props.episode))
      const mark = (played: boolean, upToHere: boolean) =>
        emit('mark', props.episode, played, upToHere)

      return {
        isActive,
        durationFormatted,
        pubDateFormatted,
        onPlay,
        onPlayNext,
        onAddToQueue,
        mark,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .cover {
    border-radius: 4px;
    object-fit: cover;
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
