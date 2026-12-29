<template>
  <div class="youtube-card" data-context-menu @click="open">
    <div class="thumbnail-container">
      <img
        v-if="video.thumbnail && !thumbnailFailed"
        :src="video.thumbnail"
        alt=""
        loading="lazy"
        class="thumbnail"
        @error="thumbnailFailed = true" />
      <Youtube v-else :size="96" class="placeholder-icon" />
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
      <span v-if="isNew" class="new-badge">{{ t('jukebox', 'New') }}</span>
      <div v-if="video.duration" class="duration-overlay">
        {{ formatDuration(video.duration) }}
      </div>

      <NcActions class="actions-button" @click.stop>
        <NcActionButton close-after-click @click="open">
          <template #icon><Play :size="20" /></template>
          {{ t('jukebox', 'Play') }}
        </NcActionButton>
        <NcActionButton close-after-click @click="playNext">
          <template #icon><SkipNext :size="20" /></template>
          {{ t('jukebox', 'Play next') }}
        </NcActionButton>
        <NcActionButton close-after-click @click="addToQueue">
          <template #icon><PlaylistPlus :size="20" /></template>
          {{ t('jukebox', 'Add to queue') }}
        </NcActionButton>
        <NcActionButton
          close-after-click
          @click="addToPlaylist([{ type: 'youtube', id: video.id }])">
          <template #icon><PlaylistStar :size="20" /></template>
          {{ t('jukebox', 'Add to playlist…') }}
        </NcActionButton>
        <NcActionLink :href="video.url" target="_blank">
          <template #icon><OpenInNew :size="20" /></template>
          {{ t('jukebox', 'Open on YouTube') }}
        </NcActionLink>
        <NcActionButton close-after-click @click="$emit('remove', video)">
          <template #icon><Delete :size="20" /></template>
          {{ t('jukebox', 'Remove') }}
        </NcActionButton>
      </NcActions>
    </div>
    <div class="metadata">
      <div class="title" :title="video.title ?? undefined">
        {{ video.title || t('jukebox', 'Untitled') }}
      </div>
      <div v-if="video.channelName" class="channel">{{ video.channelName }}</div>
    </div>
  </div>
</template>

<script lang="ts">
  import { computed, defineComponent, ref, type PropType } from 'vue'
  import { useRouter } from 'vue-router'
  import { t } from '@nextcloud/l10n'
  import NcActions from '@nextcloud/vue/components/NcActions'
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'
  import NcActionLink from '@nextcloud/vue/components/NcActionLink'
  import Youtube from '@icons/Youtube.vue'
  import Play from '@icons/Play.vue'
  import SkipNext from '@icons/SkipNext.vue'
  import PlaylistPlus from '@icons/PlaylistPlus.vue'
  import PlaylistStar from '@icons/PlaylistStar.vue'
  import { useAddToPlaylist } from '@/composables/useAddToPlaylist'
  import OpenInNew from '@icons/OpenInNew.vue'
  import Delete from '@icons/Delete.vue'
  import playback from '@/composables/usePlayback'
  import { formatDuration } from '@/utils/time'
  import type { YouTubeVideo } from '@/models/media'
  import { liveElapsed, playStateOf } from '@/composables/useNowPlaying'
  import PlayStateOverlay from '@/components/media/PlayStateOverlay.vue'

  export default defineComponent({
    name: 'YouTubeVideoItem',
    components: {
      PlayStateOverlay,
      NcActions,
      NcActionButton,
      NcActionLink,
      Youtube,
      Play,
      SkipNext,
      PlaylistPlus,
      PlaylistStar,
      OpenInNew,
      Delete,
    },
    props: {
      video: {
        type: Object as PropType<YouTubeVideo>,
        required: true,
      },
    },
    emits: ['remove'],
    setup(props) {
      const router = useRouter()
      const thumbnailFailed = ref(false)

      const open = () => router.push(`/youtube/${props.video.id}`)
      const playNext = () => playback.addAsNext({ type: 'youtube', ...props.video })
      const addToQueue = () => playback.addToQueue({ type: 'youtube', ...props.video })

      // How much of it the viewer has watched, for a video they're partway through
      const item = computed(() => ({ type: 'youtube', id: props.video.id }))
      const playState = computed(() => playStateOf(item.value))
      // While it plays, how far in it is moves with the player
      const watched = computed(() => {
        const position = liveElapsed(item.value) ?? props.video.position
        return position && props.video.duration
          ? Math.min(1, position / props.video.duration)
          : null
      })

      // Came in from a followed channel and not watched yet
      const isNew = computed(() => props.video.channel !== null && props.video.watchedAt === null)

      return {
        playState,
        t,
        isNew,
        thumbnailFailed,
        open,
        playNext,
        addToQueue,
        watched,
        formatDuration,
        addToPlaylist: useAddToPlaylist().addToPlaylist,
      }
    },
  })
</script>

<style scoped lang="scss">
  .youtube-card {
    padding: 0.75rem;
    border-radius: var(--border-radius-element);
    display: flex;
    flex-direction: column;
    cursor: pointer;
    transition: background 0.15s;

    &:hover {
      background-color: var(--color-background-hover);
    }

    &:hover .actions-button,
    &:focus-within .actions-button {
      opacity: 1;
    }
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
  }

  .thumbnail {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }

  .placeholder-icon {
    color: var(--color-text-maxcontrast);
  }

  .watched-bar {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    height: 4px;
    background: rgba(255, 255, 255, 0.3);
  }

  .watched-fill {
    height: 100%;
    background: var(--color-primary-element);
  }

  .new-badge {
    position: absolute;
    top: 0.5rem;
    left: 0.5rem;
    padding: 0.125rem 0.375rem;
    border-radius: 4px;
    background: var(--color-primary-element);
    color: var(--color-primary-element-text);
    font-size: 0.75rem;
    font-weight: bold;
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
    opacity: 0;
    transition: opacity 0.3s ease-in-out;
  }

  .metadata {
    margin-top: 0.5rem;
    min-width: 0;
  }

  .title {
    font-weight: bold;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }

  .channel {
    color: var(--color-text-maxcontrast);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
</style>
