<template>
  <div class="episode-card" :style="{ width }" @click="onClick">
    <div class="cover">
      <img v-if="episode.image" :src="episode.image" alt="" class="cover-image" loading="lazy" />
      <div v-else class="cover-image cover-image--empty">
        <Podcast :size="56" />
      </div>
      <NcButton
        class="play-button"
        variant="tertiary-no-background"
        :aria-label="
          t('jukebox', 'Play {title}', { title: episode.title || '' }, { escape: false })
        "
        @click.stop="onClick">
        <template #icon><Play :size="24" /></template>
      </NcButton>
    </div>

    <div class="metadata-container">
      <div class="metadata">
        <div class="title">{{ episode.title || 'Untitled Episode' }}</div>
        <div class="pubdate" v-if="episode.pub_date">
          {{ formatDate(episode.pub_date) }}
        </div>
        <div class="duration" v-if="episode.duration !== null">
          {{ formatDuration(episode.duration) }}
        </div>
        <div class="description" v-if="episode.description">
          {{ htmlToText(episode.description) }}
        </div>
      </div>

      <NcActions class="card-actions" @click.stop>
        <NcActionButton close-after-click @click.stop="mark(false)">
          <template #icon><Check :size="20" /></template>
          {{ t('jukebox', 'Mark as played') }}
        </NcActionButton>
        <NcActionButton close-after-click @click.stop="mark(true)">
          <template #icon><CheckAll :size="20" /></template>
          {{ t('jukebox', 'Mark as played up to here') }}
        </NcActionButton>
      </NcActions>
    </div>
  </div>
</template>

<script lang="ts">
  import { defineComponent, type PropType } from 'vue'
  import { t } from '@nextcloud/l10n'
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'
  import NcActions from '@nextcloud/vue/components/NcActions'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import Check from '@icons/Check.vue'
  import CheckAll from '@icons/CheckAll.vue'
  import Play from '@icons/Play.vue'
  import Podcast from '@icons/Podcast.vue'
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
      mark: (_episode: PodcastEpisode, _upToHere: boolean) => true,
    },
    components: {
      Check,
      CheckAll,
      Play,
      Podcast,
      NcActionButton,
      NcActions,
      NcButton,
    },
    setup(props, { emit }) {
      const onClick = () => emit('click')
      const mark = (upToHere: boolean) => emit('mark', props.episode, upToHere)

      return {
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
    .play-button {
      position: absolute;
      top: 50%;
      left: 50%;
      transform: translate(-50%, -50%);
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

    .metadata-container {
      display: flex;
      width: 100%;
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
