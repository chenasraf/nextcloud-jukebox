<template>
  <div class="queue-panel">
    <div v-if="queue.length > 0" class="queue-header">
      <span class="queue-count">{{ n('jukebox', '%n item', '%n items', queue.length) }}</span>
      <NcButton variant="tertiary" @click="clearQueue">
        <template #icon><PlaylistRemove :size="20" /></template>
        {{ t('jukebox', 'Clear queue') }}
      </NcButton>
    </div>
    <div v-if="queue.length > 0" class="queue-list">
      <ol>
        <!-- The same item can be queued twice, so its place is part of the key -->
        <li
          v-for="(media, index) in queue"
          :key="`${index}-${media.type}-${media.id}`"
          class="queue-row"
          :class="{
            current: index === currentIndex,
            dragging: index === dragFrom,
            'drop-before': dropAt === index,
            'drop-after': dropAt === index + 1 && index === queue.length - 1,
          }"
          @dragover="onDragOver(index, $event)"
          @drop.prevent="onDrop">
          <span
            class="drag-handle"
            draggable="true"
            :title="t('jukebox', 'Drag to reorder')"
            aria-hidden="true"
            @dragstart="onDragStart(index, $event)"
            @dragend="endDrag">
            <DragVertical :size="20" />
          </span>
          <SelectableItem class="queue-item" :selection="selection" :item-key="rowKey(media)">
            <ul class="queue-item-list">
              <TrackListItem
                v-if="media.type == 'track'"
                :media="media as unknown as Track"
                mediaType="track"
                @play="onPlay(index)"
                disable-play-next
                disable-add-to-queue
                show-type>
                <template #actions-end>
                  <NcActionButton :disabled="index === 0" @click.stop="move(index, index - 1)">
                    <template #icon>
                      <ArrowUp :size="20" />
                    </template>
                    {{ t('jukebox', 'Move up') }}
                  </NcActionButton>
                  <NcActionButton
                    :disabled="index === queue.length - 1"
                    @click.stop="move(index, index + 1)">
                    <template #icon>
                      <ArrowDown :size="20" />
                    </template>
                    {{ t('jukebox', 'Move down') }}
                  </NcActionButton>
                  <NcActionButton @click.stop="onRemove(index)">
                    <template #icon>
                      <Delete :size="20" />
                    </template>
                    {{ t('jukebox', 'Remove from queue') }}
                  </NcActionButton>
                </template>
              </TrackListItem>
              <PodcastEpisodeListItem
                v-else-if="media.type == 'podcast'"
                :episode="media as unknown as PodcastEpisode"
                @play="onPlay(index)"
                disable-play-next
                disable-add-to-queue
                show-type>
                <template #actions-end>
                  <NcActionButton :disabled="index === 0" @click.stop="move(index, index - 1)">
                    <template #icon>
                      <ArrowUp :size="20" />
                    </template>
                    {{ t('jukebox', 'Move up') }}
                  </NcActionButton>
                  <NcActionButton
                    :disabled="index === queue.length - 1"
                    @click.stop="move(index, index + 1)">
                    <template #icon>
                      <ArrowDown :size="20" />
                    </template>
                    {{ t('jukebox', 'Move down') }}
                  </NcActionButton>
                  <NcActionButton @click.stop="onRemove(index)">
                    <template #icon>
                      <Delete :size="20" />
                    </template>
                    {{ t('jukebox', 'Remove from queue') }}
                  </NcActionButton>
                </template>
              </PodcastEpisodeListItem>
              <RadioStationListItem
                v-else-if="media.type == 'radio'"
                :station="media as unknown as RadioStation"
                @play="onPlay(index)"
                disable-play-next
                disable-add-to-queue
                show-type>
                <template #actions-end>
                  <NcActionButton :disabled="index === 0" @click.stop="move(index, index - 1)">
                    <template #icon>
                      <ArrowUp :size="20" />
                    </template>
                    {{ t('jukebox', 'Move up') }}
                  </NcActionButton>
                  <NcActionButton
                    :disabled="index === queue.length - 1"
                    @click.stop="move(index, index + 1)">
                    <template #icon>
                      <ArrowDown :size="20" />
                    </template>
                    {{ t('jukebox', 'Move down') }}
                  </NcActionButton>
                  <NcActionButton @click.stop="onRemove(index)">
                    <template #icon>
                      <Delete :size="20" />
                    </template>
                    {{ t('jukebox', 'Remove from queue') }}
                  </NcActionButton>
                </template>
              </RadioStationListItem>
              <VideoListItem
                v-else-if="media.type == 'video'"
                :video="media as unknown as Video"
                @play="onPlay(index)"
                disable-play-next
                disable-add-to-queue
                show-type>
                <template #actions-end>
                  <NcActionButton :disabled="index === 0" @click.stop="move(index, index - 1)">
                    <template #icon>
                      <ArrowUp :size="20" />
                    </template>
                    {{ t('jukebox', 'Move up') }}
                  </NcActionButton>
                  <NcActionButton
                    :disabled="index === queue.length - 1"
                    @click.stop="move(index, index + 1)">
                    <template #icon>
                      <ArrowDown :size="20" />
                    </template>
                    {{ t('jukebox', 'Move down') }}
                  </NcActionButton>
                  <NcActionButton @click.stop="onRemove(index)">
                    <template #icon>
                      <Delete :size="20" />
                    </template>
                    {{ t('jukebox', 'Remove from queue') }}
                  </NcActionButton>
                </template>
              </VideoListItem>
              <NcListItem
                v-else-if="media.type == 'youtube'"
                :name="String(media.title || t('jukebox', 'Untitled'))"
                :active="index === currentIndex"
                :bold="false"
                @click.prevent="onPlay(index)">
                <template #icon>
                  <MediaCover
                    :src="media.thumbnail ? String(media.thumbnail) : null"
                    :state="index === currentIndex ? (isPlaying ? 'playing' : 'paused') : null"
                    hover-play
                    :icon="icons.Youtube"
                    :badge="icons.Youtube"
                    :badge-label="t('jukebox', 'YouTube')" />
                </template>
                <template #subname>{{ media.channelName || '' }}</template>
                <template #actions>
                  <NcActionButton :disabled="index === 0" @click.stop="move(index, index - 1)">
                    <template #icon>
                      <ArrowUp :size="20" />
                    </template>
                    {{ t('jukebox', 'Move up') }}
                  </NcActionButton>
                  <NcActionButton
                    :disabled="index === queue.length - 1"
                    @click.stop="move(index, index + 1)">
                    <template #icon>
                      <ArrowDown :size="20" />
                    </template>
                    {{ t('jukebox', 'Move down') }}
                  </NcActionButton>
                  <NcActionButton @click.stop="onRemove(index)">
                    <template #icon>
                      <Delete :size="20" />
                    </template>
                    {{ t('jukebox', 'Remove from queue') }}
                  </NcActionButton>
                </template>
              </NcListItem>
              <NcListItem
                v-else-if="media.type == 'audiobook'"
                :name="String(media.title)"
                :active="index === currentIndex"
                :bold="false"
                @click.prevent="onPlay(index)">
                <template #icon>
                  <MediaCover
                    :src="audiobookCover(media)"
                    :state="index === currentIndex ? (isPlaying ? 'playing' : 'paused') : null"
                    hover-play
                    :icon="icons.BookOpenVariant"
                    :badge="icons.BookOpenVariant"
                    :badge-label="t('jukebox', 'Audiobook')" />
                </template>
                <template #subname>{{ media.artist || '' }}</template>
                <template #actions>
                  <NcActionButton :disabled="index === 0" @click.stop="move(index, index - 1)">
                    <template #icon>
                      <ArrowUp :size="20" />
                    </template>
                    {{ t('jukebox', 'Move up') }}
                  </NcActionButton>
                  <NcActionButton
                    :disabled="index === queue.length - 1"
                    @click.stop="move(index, index + 1)">
                    <template #icon>
                      <ArrowDown :size="20" />
                    </template>
                    {{ t('jukebox', 'Move down') }}
                  </NcActionButton>
                  <NcActionButton @click.stop="onRemove(index)">
                    <template #icon>
                      <Delete :size="20" />
                    </template>
                    {{ t('jukebox', 'Remove from queue') }}
                  </NcActionButton>
                </template>
              </NcListItem>
            </ul>
          </SelectableItem>
        </li>
      </ol>
    </div>
    <p v-else class="empty-message">{{
      t('jukebox', 'Nothing is queued. Play something, or add it with “Add to queue”.')
    }}</p>
  </div>
</template>

<script lang="ts">
  import { computed, defineComponent, markRaw, ref } from 'vue'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection, type SelectionAction } from '@/composables/useSelection'
  import {
    markActions,
    moveActions,
    playlistAction,
    type MarkTarget,
  } from '@/utils/selectionActions'
  import type { PlaylistTarget } from '@/composables/useAddToPlaylist'
  import PlaylistRemoveIcon from '@icons/PlaylistRemove.vue'
  import { axios } from '@/axios'
  import MediaCover from '@/components/media/MediaCover.vue'
  import { n, t } from '@nextcloud/l10n'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import PlaylistRemove from '@icons/PlaylistRemove.vue'
  import TrackListItem from '@/components/media/TrackListItem.vue'
  import PodcastEpisodeListItem from '@/components/media/PodcastEpisodeListItem.vue'
  import RadioStationListItem from '@/components/media/RadioStationListItem.vue'
  import VideoListItem from '@/components/media/VideoListItem.vue'
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'
  import NcListItem from '@nextcloud/vue/components/NcListItem'
  import Delete from '@icons/Delete.vue'
  import ArrowUp from '@icons/ArrowUp.vue'
  import ArrowDown from '@icons/ArrowDown.vue'
  import DragVertical from '@icons/DragVertical.vue'
  import BookOpenVariant from '@icons/BookOpenVariant.vue'
  import Youtube from '@icons/Youtube.vue'
  import playback, { type Playable } from '@/composables/usePlayback'
  import type { Track, PodcastEpisode, RadioStation, Video } from '@/models/media'

  export default defineComponent({
    name: 'QueuePanel',
    components: {
      SelectableItem,
      MediaCover,
      NcButton,
      PlaylistRemove,
      TrackListItem,
      PodcastEpisodeListItem,
      RadioStationListItem,
      VideoListItem,
      NcActionButton,
      NcListItem,
      Delete,
      ArrowUp,
      ArrowDown,
      DragVertical,
    },
    setup() {
      const onPlay = (index: number) => playback.playIndex(index)
      const onRemove = (index: number) => playback.removeAt(index)
      const move = (from: number, to: number) => playback.moveInQueue(from, to)

      /** The row being dragged, and the gap it would land in (0 is above the first row) */
      const dragFrom = ref<number | null>(null)
      const dropAt = ref<number | null>(null)

      const onDragStart = (index: number, event: DragEvent) => {
        dragFrom.value = index
        if (event.dataTransfer) {
          event.dataTransfer.effectAllowed = 'move'
          // Firefox starts no drag without data
          event.dataTransfer.setData('text/plain', String(index))
          const row = (event.currentTarget as HTMLElement).closest('.queue-row')
          if (row) event.dataTransfer.setDragImage(row, 16, 16)
        }
      }
      const onDragOver = (index: number, event: DragEvent) => {
        if (dragFrom.value === null) return
        event.preventDefault()
        if (event.dataTransfer) event.dataTransfer.dropEffect = 'move'
        const box = (event.currentTarget as HTMLElement).getBoundingClientRect()
        dropAt.value = event.clientY < box.top + box.height / 2 ? index : index + 1
      }
      const endDrag = () => {
        dragFrom.value = null
        dropAt.value = null
      }
      const onDrop = () => {
        const from = dragFrom.value
        const gap = dropAt.value
        endDrag()
        if (from === null || gap === null) return
        // Taking the row out first closes its gap, so the ones below move up by one
        move(from, gap > from ? gap - 1 : gap)
      }

      const icons = markRaw({ Youtube, BookOpenVariant })
      // A chapter from a shared playlist brings the share's address for its cover
      const audiobookCover = (media: Playable) =>
        typeof media.cover === 'string'
          ? media.cover
          : `${axios.defaults.baseURL}/audiobooks/${media.bookId}/cover`

      // Each row knows its place, for moving and removing by place
      type Row = { media: Playable; index: number }
      const rows = computed<Row[]>(() =>
        (playback.queue.value as unknown as Playable[]).map((media, index) => ({ media, index })),
      )
      // Each queued item keeps its key as it moves, so moving a selection keeps it selected
      const keys = new WeakMap<object, string>()
      let nextKey = 0
      const rowKey = (media: Playable) => {
        let key = keys.get(media)
        if (key === undefined) {
          key = `q${nextKey++}`
          keys.set(media, key)
        }
        return key
      }
      const selection = useSelection(
        () => rows.value,
        (row) => rowKey(row.media),
      )
      const toTarget = ({ media }: Row): PlaylistTarget | null => {
        switch (media.type) {
          case 'track':
          case 'podcast':
          case 'video':
          case 'youtube':
            return { type: media.type, id: media.id }
          case 'radio':
            return typeof media.remoteUuid === 'string'
              ? { type: 'radio', id: media.remoteUuid }
              : null
          case 'audiobook':
            // One chapter can go in a playlist; a whole file of a book can't
            return typeof media.position === 'number'
              ? { type: 'chapter', id: `${media.bookId}:${media.position}` }
              : null
          default:
            return null
        }
      }
      // Episodes and chapters keep whether they were played; one from a playlist
      // shared with you is the owner's to mark
      const toMark = ({ media }: Row): MarkTarget | null => {
        if (media.shared) return null
        if (media.type === 'podcast') return { kind: 'episode', id: media.id }
        if (media.type === 'audiobook' && typeof media.position === 'number') {
          return { kind: 'chapter', bookId: String(media.bookId), position: media.position }
        }
        return null
      }
      registerSelection(
        selection,
        computed((): SelectionAction<Row>[] => [
          playlistAction(toTarget),
          ...(selection.items.value.some((row) => toMark(row)) ? markActions(toMark) : []),
          // The player keeps track of what's playing as rows move
          ...moveActions(
            (row: Row) => row.index,
            () => playback.queue.value.length,
            (moves) => {
              for (const [from, to] of moves) playback.moveInQueue(from, to)
            },
          ),
          {
            id: 'remove',
            label: t('jukebox', 'Remove from queue'),
            icon: markRaw(PlaylistRemoveIcon),
            danger: true,
            // From the end, so the places of the ones still to go don't shift
            run: (items) => {
              for (const row of [...items].sort((a, b) => b.index - a.index)) {
                playback.removeAt(row.index)
              }
            },
          },
        ]),
      )

      return {
        selection,
        rowKey,
        icons,
        audiobookCover,
        n,
        clearQueue: () => playback.clearQueue(),
        queue: playback.queue,
        currentIndex: playback.currentIndex,
        isPlaying: playback.isPlaying,
        onPlay,
        onRemove,
        move,
        dragFrom,
        dropAt,
        onDragStart,
        onDragOver,
        onDrop,
        endDrag,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .queue-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0 0.25rem 0.25rem 0.5rem;
  }

  .queue-count {
    color: var(--color-text-maxcontrast);
  }

  .queue-list ol,
  .queue-item-list {
    padding: 0;
    margin: 0;
    list-style: none;
  }

  .queue-row {
    position: relative;
    display: flex;
    align-items: center;
    border-radius: var(--border-radius-large);

    &.current {
      background: var(--color-primary-element-light);
    }

    &.dragging {
      opacity: 0.4;
    }

    &.drop-before::before,
    &.drop-after::after {
      content: '';
      position: absolute;
      left: 0;
      right: 0;
      height: 2px;
      background: var(--color-primary-element);
    }

    &.drop-before::before {
      top: -1px;
    }

    &.drop-after::after {
      bottom: -1px;
    }
  }

  .queue-item {
    flex: 1;
    min-width: 0;
  }

  .drag-handle {
    display: flex;
    align-items: center;
    align-self: stretch;
    padding: 0 2px;
    color: var(--color-text-maxcontrast);
    cursor: grab;

    &:active {
      cursor: grabbing;
    }
  }

  .empty-message {
    color: var(--color-text-maxcontrast);
    padding: 1em 0;
    text-align: center;
  }
</style>
