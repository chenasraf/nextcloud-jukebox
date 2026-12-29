<template>
  <div class="video-card" data-context-menu :style="{ width }" @click="handleClick">
    <div class="thumbnail-container">
      <img
        v-if="video.thumbnail && !posterFailed"
        :src="video.thumbnail"
        alt=""
        loading="lazy"
        class="thumbnail"
        @error="posterFailed = true" />
      <VideoIcon v-else :size="96" class="placeholder-icon" />
      <PlayStateOverlay :state="playState" :icon-size="64" />
      <div
        v-if="watched !== null"
        class="watched-bar"
        role="progressbar"
        :aria-valuenow="Math.round(watched * 100)"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-label="t('jukebox', 'Watched')">
        <div class="watched-fill" :style="{ width: `${watched * 100}%` }" />
      </div>
      <div class="duration-overlay" v-if="video.duration">
        {{ formatDuration(video.duration) }}
      </div>

      <NcActions class="actions-button" @click.stop="null">
        <NcActionButton @click.stop="handleClick">
          <template #icon>
            <Play :size="20" />
          </template>
          Play
        </NcActionButton>

        <NcActionButton @click.stop="onPlayNext">
          <template #icon>
            <SkipNext :size="20" />
          </template>
          Play Next
        </NcActionButton>

        <NcActionButton @click.stop="onAddToQueue">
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
      </NcActions>
    </div>
    <div class="metadata">
      <div class="title">
        <template v-if="asEpisode && video.episode != null">
          {{ t('jukebox', 'Episode {number}', { number: video.episode })
          }}<template v-if="video.episodeTitle"> · {{ video.episodeTitle }}</template>
        </template>
        <template v-else>{{ video.title || t('jukebox', 'Untitled') }}</template>
      </div>
      <div class="info">
        <span v-if="video.width && video.height" class="resolution">
          {{ video.width }}×{{ video.height }}
        </span>
        <span v-if="video.year" class="year">{{ video.year }}</span>
      </div>
    </div>
  </div>
</template>

<script lang="ts">
  import NcActionLink from '@nextcloud/vue/components/NcActionLink'
  import FolderOpenOutline from '@icons/FolderOpenOutline.vue'
  import { filesUrl } from '@/utils/files'
  import PlaylistStar from '@icons/PlaylistStar.vue'
  import { useAddToPlaylist } from '@/composables/useAddToPlaylist'
  import { computed, defineComponent, ref, type PropType } from 'vue'
  import { useRouter } from 'vue-router'
  import { t } from '@nextcloud/l10n'
  import type { Video } from '@/models/media'
  import { liveElapsed, playStateOf } from '@/composables/useNowPlaying'
  import PlayStateOverlay from '@/components/media/PlayStateOverlay.vue'
  import playback from '@/composables/usePlayback'

  import NcActions from '@nextcloud/vue/components/NcActions'
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'
  import VideoIcon from '@icons/Video.vue'
  import Play from '@icons/Play.vue'
  import SkipNext from '@icons/SkipNext.vue'
  import PlaylistPlus from '@icons/PlaylistPlus.vue'

  export default defineComponent({
    name: 'VideoGalleryItem',
    props: {
      video: {
        type: Object as PropType<Video>,
        required: true,
      },
      width: {
        type: String,
        default: '200px',
      },
      /** On a show's page: name the episode rather than repeating the file's title */
      asEpisode: {
        type: Boolean,
        default: false,
      },
    },
    components: {
      PlayStateOverlay,
      NcActionLink,
      FolderOpenOutline,
      PlaylistStar,
      VideoIcon,
      NcActions,
      NcActionButton,
      Play,
      SkipNext,
      PlaylistPlus,
    },
    setup(props) {
      const router = useRouter()
      const posterFailed = ref(false)

      const formatDuration = (seconds: number): string => {
        const hours = Math.floor(seconds / 3600)
        const minutes = Math.floor((seconds % 3600) / 60)
        const secs = seconds % 60

        if (hours > 0) {
          return `${hours}:${minutes.toString().padStart(2, '0')}:${secs
            .toString()
            .padStart(2, '0')}`
        }
        return `${minutes}:${secs.toString().padStart(2, '0')}`
      }

      const handleClick = () => {
        router.push(`/videos/${props.video.id}`)
      }

      const onPlayNext = () => {
        playback.addAsNext({ type: 'video', ...props.video })
      }

      const onAddToQueue = () => {
        playback.addToQueue({ type: 'video', ...props.video })
      }

      // How much of it the viewer has watched, for a video they're partway through
      const item = computed(() => ({ type: 'video', id: props.video.id }))
      const playState = computed(() => playStateOf(item.value))
      // While it plays, how far in it is moves with the player
      const watched = computed(() => {
        const position = liveElapsed(item.value) ?? props.video.position
        return position && props.video.duration
          ? Math.min(1, position / props.video.duration)
          : null
      })

      return {
        playState,
        addToPlaylist: useAddToPlaylist().addToPlaylist,
        filesUrl,
        t,
        watched,
        posterFailed,
        formatDuration,
        handleClick,
        onPlayNext,
        onAddToQueue,
        width: props.width,
      }
    },
  })
</script>

<style scoped lang="scss">
  .video-card {
    padding: 0.75rem;
    border-radius: var(--border-radius-element);
    display: flex;
    flex-direction: column;
    align-items: start;
    transition: background 0.15s;
    position: relative;

    &,
    & * {
      cursor: pointer;
    }

    &:hover {
      background-color: var(--color-background-hover);
    }

    .thumbnail-container {
      position: relative;
      width: 100%;
      aspect-ratio: 16 / 9;
      border-radius: 8px;
      overflow: hidden;
      background-color: var(--color-background-dark);
      display: flex;
      align-items: center;
      justify-content: center;

      .thumbnail {
        width: 100%;
        height: 100%;
        object-fit: cover;
      }

      .placeholder-icon {
        color: var(--color-text-maxcontrast);
      }

      .duration-overlay {
        position: absolute;
        bottom: 0.5rem;
        right: 0.5rem;
        background-color: rgba(0, 0, 0, 0.8);
        color: white;
        padding: 0.125rem 0.375rem;
        border-radius: 4px;
        font-size: 0.75rem;
        font-weight: 500;
      }

      .actions-button {
        position: absolute;
        top: 0.5rem;
        right: 0.5rem;
        transition: opacity 0.3s ease-in-out;
        opacity: 0;
        z-index: 10;
      }
    }

    &:hover .actions-button {
      opacity: 1;
    }

    .metadata {
      margin-top: 0.5rem;
      width: 100%;

      .title {
        font-weight: bold;
        font-size: 1rem;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
      }

      .info {
        display: flex;
        gap: 0.5rem;
        font-size: 0.85rem;
        color: var(--color-text-maxcontrast);
        margin-top: 0.25rem;

        .resolution::after {
          content: '•';
          margin-left: 0.5rem;
        }

        .resolution:last-child::after {
          content: '';
        }
      }
    }
  }

  .watched-bar {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    height: 4px;
    background: rgba(0, 0, 0, 0.5);
  }

  .watched-fill {
    height: 100%;
    background: var(--color-primary-element);
  }
</style>
