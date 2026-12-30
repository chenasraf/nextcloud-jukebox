<template>
  <div class="episode-card" data-context-menu :style="{ width }" @click="onClick">
    <div class="cover">
      <img v-if="episode.image" :src="episode.image" alt="" class="cover-image" loading="lazy" />
      <div v-else class="cover-image cover-image--empty">
        <Podcast :size="56" />
      </div>
      <span v-if="pending" class="pending-overlay" :title="t('jukebox', 'Updating…')">
        <NcLoadingIcon :size="28" appearance="light" />
      </span>
      <PlayStateOverlay
        v-else-if="playState"
        class="cover-state"
        :state="playState"
        :icon-size="56" />
      <NcButton
        v-else
        class="play-button"
        variant="tertiary-no-background"
        :aria-label="
          t('jukebox', 'Play {title}', { title: episode.title || '' }, { escape: false })
        "
        @click.stop="onClick">
        <template #icon><Play :size="24" /></template>
      </NcButton>
      <div
        v-if="progress !== null"
        class="progress"
        role="progressbar"
        :aria-valuenow="Math.round(progress * 100)"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-label="t('jukebox', 'Listened')">
        <div class="progress-fill" :style="{ width: `${progress * 100}%` }" />
      </div>
    </div>

    <div class="metadata-container">
      <div class="metadata">
        <div class="title">{{ episode.title || 'Untitled Episode' }}</div>
        <div class="pubdate" v-if="episode.pub_date">
          {{ formatDate(episode.pub_date) }}
        </div>
        <div class="duration" v-if="episode.duration !== null">
          {{ formatDuration(episode.duration) }}
          <template v-if="timeLeft">
            · {{ t('jukebox', '{time} left', { time: timeLeft }) }}</template
          >
        </div>
        <div class="description" v-if="episode.description">
          {{ htmlToText(episode.description) }}
        </div>
      </div>

      <NcActions class="card-actions" @click.stop>
        <NcActionRouter v-if="episode.subscription_id" :to="`/podcasts/${episode.subscription_id}`">
          <template #icon><Podcast :size="20" /></template>
          {{ t('jukebox', 'Open podcast') }}
        </NcActionRouter>
        <NcActionButton close-after-click @click.stop="playNext">
          <template #icon><SkipNext :size="20" /></template>
          {{ t('jukebox', 'Play next') }}
        </NcActionButton>
        <NcActionButton close-after-click @click.stop="addToQueue">
          <template #icon><PlaylistPlus :size="20" /></template>
          {{ t('jukebox', 'Add to queue') }}
        </NcActionButton>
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
      </NcActions>
    </div>
  </div>
</template>

<script lang="ts">
  import { computed, defineComponent, type PropType } from 'vue'
  import { t } from '@nextcloud/l10n'
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'
  import NcActions from '@nextcloud/vue/components/NcActions'
  import NcActionRouter from '@nextcloud/vue/components/NcActionRouter'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import { usePendingEpisodes } from '@/composables/usePendingEpisodes'
  import Check from '@icons/Check.vue'
  import SkipNext from '@icons/SkipNext.vue'
  import PlaylistPlus from '@icons/PlaylistPlus.vue'
  import playback, { podcastEpisodeToPlayable } from '@/composables/usePlayback'
  import { liveElapsed, playStateOf } from '@/composables/useNowPlaying'
  import PlayStateOverlay from '@/components/media/PlayStateOverlay.vue'
  import CheckAll from '@icons/CheckAll.vue'
  import Play from '@icons/Play.vue'
  import Podcast from '@icons/Podcast.vue'
  import Undo from '@icons/Undo.vue'
  import type { PodcastEpisode } from '@/models/media'
  import { formatDuration, formatDate } from '@/utils/time'
  import { htmlToText } from '@/utils/text'

  export default defineComponent({
    name: 'PodcastEpCardItem',
    props: {
      episode: {
        type: Object as PropType<PodcastEpisode>,
        required: true,
      },
      width: {
        type: String,
        default: '100%',
      },
    },
    emits: {
      click: () => true,
      mark: (_episode: PodcastEpisode, _played: boolean, _upToHere: boolean) => true,
    },
    components: {
      PlayStateOverlay,
      NcLoadingIcon,
      Check,
      CheckAll,
      Play,
      Podcast,
      NcActionButton,
      NcActions,
      NcActionRouter,
      SkipNext,
      PlaylistPlus,
      NcButton,
      Undo,
    },
    setup(props, { emit }) {
      const onClick = () => emit('click')
      const { isPending } = usePendingEpisodes()
      const pending = computed(() => isPending(props.episode.id))
      const mark = (played: boolean, upToHere: boolean) =>
        emit('mark', props.episode, played, upToHere)
      const item = computed(() => ({ type: 'podcast', id: props.episode.id }))
      const playState = computed(() => playStateOf(item.value))
      // While it plays, how far in it is moves with the player
      const elapsed = computed(() => liveElapsed(item.value) ?? props.episode.position)
      // Partway through counts too: marking it unplayed is the way to start it
      // over and take it out of Continue listening
      const started = computed(() => props.episode.played || (elapsed.value ?? 0) > 0)
      const progress = computed(() => {
        const { duration } = props.episode
        const position = elapsed.value
        if ((props.episode.played && !playState.value) || !position || !duration) return null
        return Math.min(1, position / duration)
      })

      const timeLeft = computed(() => {
        const { duration } = props.episode
        const position = elapsed.value
        return progress.value !== null && duration && position
          ? formatDuration(Math.max(0, duration - position))
          : null
      })

      const playNext = () => playback.addAsNext(podcastEpisodeToPlayable(props.episode))
      const addToQueue = () => playback.addToQueue(podcastEpisodeToPlayable(props.episode))

      return {
        playState,
        playNext,
        addToQueue,
        pending,
        started,
        progress,
        timeLeft,
        onClick,
        mark,
        formatDate,
        formatDuration,
        htmlToText,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .episode-card {
    padding: 0.75rem;
    border-radius: var(--border-radius-element);
    display: flex;
    align-items: start;
    transition: background 0.15s;
    position: relative;
    gap: 1rem;

    &,
    & * {
      cursor: pointer;
    }

    &:hover {
      background-color: var(--color-background-hover);
    }

    .cover {
      position: relative;
      flex-shrink: 0;
      width: 128px;
      height: 128px;
    }

    .progress {
      position: absolute;
      // Over the playing overlay
      z-index: 2;
      inset: auto 6px 6px;
      height: 4px;
      border-radius: 2px;
      background-color: rgb(0 0 0 / 45%);
      overflow: hidden;
    }

    .progress-fill {
      height: 100%;
      background-color: var(--color-primary-element);
    }

    // The overlay takes its rounding from here
    .cover-state {
      border-radius: 8px;
    }

    .cover-image {
      width: 100%;
      height: 100%;
      object-fit: cover;
      border-radius: 8px;

      &--empty {
        display: flex;
        align-items: center;
        justify-content: center;
        background-color: var(--color-background-dark);
        color: var(--color-text-maxcontrast);
      }
    }

    // A dark disc with a light ring: the disc shows on light covers, the ring on dark ones
    // Dark enough to show the spinner on any artwork, or on the placeholder
    .pending-overlay {
      position: absolute;
      inset: 0;
      display: flex;
      align-items: center;
      justify-content: center;
      border-radius: inherit;
      background: rgb(0 0 0 / 55%);
    }

    // Centred by margins: NcButton sets its own transform while pressed
    .play-button {
      position: absolute;
      inset: 0;
      margin: auto;
      width: 48px !important;
      min-width: 48px !important;
      height: 48px !important;
      border-radius: 50% !important;
      background-color: rgb(0 0 0 / 60%) !important;
      box-shadow:
        0 0 0 2px rgb(255 255 255 / 85%),
        0 2px 8px rgb(0 0 0 / 40%);
      color: #fff !important;

      &:hover,
      &:focus-visible {
        background-color: rgb(0 0 0 / 75%) !important;
      }
    }

    // min-width lets long titles and links shrink to the row rather than widen it
    .metadata-container {
      display: flex;
      flex: 1;
      min-width: 0;
      gap: 0.5rem;
    }

    .metadata {
      flex: 1;
      overflow: hidden;

      .title {
        font-weight: bold;
        font-size: 1.1rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
      }

      .pubdate,
      .duration {
        font-size: 0.85rem;
        color: var(--color-text-maxcontrast);
        margin-top: 0.2rem;
      }

      .description {
        font-size: 0.85rem;
        color: var(--color-text-maxcontrast);
        margin-top: 0.25rem;
        display: -webkit-box;
        -webkit-box-orient: vertical;
        -webkit-line-clamp: 2;
        line-clamp: 2;
        overflow: hidden;
        // Without line-clamp support, cap at two lines of whatever line-height the theme sets
        max-height: 2lh;
      }
    }

    .card-actions {
      position: absolute;
      top: 0.5rem;
      right: 0.5rem;
      transition: opacity 0.3s ease-in-out;
      opacity: 0;
    }

    &:hover .card-actions,
    .card-actions:focus-within {
      opacity: 1;
    }
  }
</style>
