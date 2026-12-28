<template>
  <div class="queue-panel">
    <div v-if="queue.length > 0" class="queue-list">
      <ul>
        <!-- The same item can be queued twice, so its place is part of the key -->
        <template v-for="(media, index) in queue" :key="`${index}-${media.type}-${media.id}`">
          <TrackListItem
            v-if="media.type == 'track'"
            :media="media as unknown as Track"
            mediaType="track"
            @play="onPlay(media)"
            disable-play-next
            disable-add-to-queue>
            <template #actions-end>
              <NcActionButton @click.stop="onRemove(media)">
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
            @play="onPlay(media)"
            disable-play-next
            disable-add-to-queue>
            <template #actions-end>
              <NcActionButton @click.stop="onRemove(media)">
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
            @play="onPlay(media)"
            disable-play-next
            disable-add-to-queue>
            <template #actions-end>
              <NcActionButton @click.stop="onRemove(media)">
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
            @play="onPlay(media)"
            disable-play-next
            disable-add-to-queue>
            <template #actions-end>
              <NcActionButton @click.stop="onRemove(media)">
                <template #icon>
                  <Delete :size="20" />
                </template>
                {{ t('jukebox', 'Remove from queue') }}
              </NcActionButton>
            </template>
          </VideoListItem>
          <NcListItem
            v-else-if="media.type == 'audiobook'"
            :name="String(media.title)"
            :bold="false"
            @click.prevent="onPlay(media)">
            <template #icon>
              <BookOpenVariant :size="44" />
            </template>
            <template #subname>{{ media.artist || '' }}</template>
            <template #actions>
              <NcActionButton @click.stop="onRemove(media)">
                <template #icon>
                  <Delete :size="20" />
                </template>
                {{ t('jukebox', 'Remove from queue') }}
              </NcActionButton>
            </template>
          </NcListItem>
        </template>
      </ul>
    </div>
    <p v-else class="empty-message">{{
      t('jukebox', 'Nothing is queued. Play something, or add it with “Add to queue”.')
    }}</p>
  </div>
</template>

<script lang="ts">
  import { defineComponent } from 'vue'
  import { t } from '@nextcloud/l10n'
  import TrackListItem from '@/components/media/TrackListItem.vue'
  import PodcastEpisodeListItem from '@/components/media/PodcastEpisodeListItem.vue'
  import RadioStationListItem from '@/components/media/RadioStationListItem.vue'
  import VideoListItem from '@/components/media/VideoListItem.vue'
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'
  import NcListItem from '@nextcloud/vue/components/NcListItem'
  import Delete from '@icons/Delete.vue'
  import BookOpenVariant from '@icons/BookOpenVariant.vue'
  import playback, { toPlayable, type Playable } from '@/composables/usePlayback'
  import type { Track, PodcastEpisode, RadioStation, Video } from '@/models/media'

  export default defineComponent({
    name: 'QueuePanel',
    components: {
      TrackListItem,
      PodcastEpisodeListItem,
      RadioStationListItem,
      VideoListItem,
      NcActionButton,
      NcListItem,
      BookOpenVariant,
      Delete,
    },
    setup() {
      const onPlay = (media: Playable) => playback.playFromQueue(toPlayable(media))
      const onRemove = (media: Playable) => playback.removeFromQueue(toPlayable(media))
      return { queue: playback.queue, onPlay, onRemove, t }
    },
  })
</script>

<style scoped>
  .queue-list ul {
    padding: 0;
    margin: 0;
  }

  .empty-message {
    color: var(--color-text-maxcontrast);
    padding: 1em 0;
    text-align: center;
  }
</style>
