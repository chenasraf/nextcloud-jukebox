<template>
  <Page placeholder="video" :loader="loader" :error-message="errorMessage">
    <template #title>{{ t('jukebox', 'YouTube') }}</template>
    <template #title-actions>
      <PlayShuffleButtons :items="playAll" />
      <SortMenu v-if="videos.length" :sort="sort" />
    </template>

    <form class="add-form" @submit.prevent="add">
      <NcTextField
        v-model="link"
        class="add-form__field"
        :label="t('jukebox', 'YouTube video or channel link')"
        :placeholder="t('jukebox', 'https://www.youtube.com/…')"
        :disabled="adding"
        :error="!!addError"
        :helper-text="addError" />
      <NcButton type="submit" variant="primary" :disabled="adding || !link.trim()">
        <template #icon>
          <NcLoadingIcon v-if="adding" :size="20" />
          <Plus v-else :size="20" />
        </template>
        {{ isChannelLink ? t('jukebox', 'Follow channel') : t('jukebox', 'Add video') }}
      </NcButton>
      <NcButton
        v-if="channels.length"
        variant="secondary"
        :disabled="refreshing"
        :aria-label="t('jukebox', 'Check channels for new videos')"
        :title="t('jukebox', 'Check channels for new videos')"
        @click="refresh">
        <template #icon>
          <NcLoadingIcon v-if="refreshing" :size="20" />
          <Refresh v-else :size="20" />
        </template>
      </NcButton>
    </form>

    <template v-if="channels.length">
      <h4>{{ t('jukebox', 'Channels') }}</h4>
      <ul class="channels" :aria-label="t('jukebox', 'Show the videos of one channel')">
        <li>
          <NcButton
            :variant="selectedChannel === null ? 'primary' : 'tertiary'"
            :pressed="selectedChannel === null"
            @click="selectedChannel = null">
            {{ t('jukebox', 'All') }}
          </NcButton>
        </li>
        <li v-for="channel in channels" :key="channel.id" class="channel" data-context-menu>
          <NcButton
            :variant="selectedChannel === channel.id ? 'primary' : 'tertiary'"
            :pressed="selectedChannel === channel.id"
            :title="channel.lastError ?? undefined"
            @click="selectedChannel = selectedChannel === channel.id ? null : channel.id">
            <template #icon>
              <img
                v-if="channel.thumbnail"
                :src="channel.thumbnail"
                alt=""
                class="channel__avatar"
                loading="lazy" />
              <AlertCircleOutline v-else-if="channel.lastError" :size="20" />
              <Youtube v-else :size="20" />
            </template>
            {{ channel.title || channel.channelId }}
            <span v-if="newCount(channel.id)" class="channel__new">
              {{ newCount(channel.id) }}
            </span>
          </NcButton>
          <NcActions :aria-label="t('jukebox', 'Channel actions')">
            <NcActionLink :href="channel.url" target="_blank">
              <template #icon><OpenInNew :size="20" /></template>
              {{ t('jukebox', 'Open on YouTube') }}
            </NcActionLink>
            <NcActionCheckbox
              :model-value="channel.notifyNewVideos"
              @update:model-value="setNotify(channel, $event)">
              {{ t('jukebox', 'Notify about new videos') }}
            </NcActionCheckbox>
            <NcActionButton close-after-click @click="unfollow(channel)">
              <template #icon><Delete :size="20" /></template>
              {{ t('jukebox', 'Unfollow') }}
            </NcActionButton>
          </NcActions>
        </li>
      </ul>
    </template>

    <template v-if="inProgress.length">
      <h4>{{ t('jukebox', 'Continue watching') }}</h4>
      <div class="video-gallery">
        <SelectableItem
          v-for="video in inProgress"
          :key="'continue-' + video.id"
          :selection="selection"
          :item-key="String(video.id)"
          layout="card">
          <YouTubeVideoItem :video="video" @remove="remove" />
        </SelectableItem>
      </div>
    </template>

    <h4 v-if="(inProgress.length || channels.length) && shown.length">
      {{ selectedTitle ?? t('jukebox', 'All videos') }}
    </h4>
    <div class="video-gallery">
      <SelectableItem
        v-for="video in shown"
        :key="video.id"
        :selection="selection"
        :item-key="String(video.id)"
        layout="card">
        <YouTubeVideoItem :video="video" @remove="remove" />
      </SelectableItem>
    </div>

    <NcEmptyContent
      v-if="!videos.length"
      :name="t('jukebox', 'No YouTube videos yet')"
      :description="
        t(
          'jukebox',
          'Paste a link to a YouTube video to add it, or to a channel to follow it and get its new videos. They play here, in YouTube’s own player.',
        )
      ">
      <template #icon><Youtube /></template>
    </NcEmptyContent>
  </Page>
</template>

<script lang="ts">
  import PlayShuffleButtons from '@/components/PlayShuffleButtons.vue'
  import { computed, defineComponent, markRaw, ref } from 'vue'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection, type SelectionAction } from '@/composables/useSelection'
  import { forEachItem, playlistAction, queueActions } from '@/utils/selectionActions'
  import DeleteIcon from '@icons/Delete.vue'
  import { n, t } from '@nextcloud/l10n'
  import { showError, showSuccess } from '@nextcloud/dialogs'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcTextField from '@nextcloud/vue/components/NcTextField'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
  import NcActions from '@nextcloud/vue/components/NcActions'
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'
  import NcActionLink from '@nextcloud/vue/components/NcActionLink'
  import NcActionCheckbox from '@nextcloud/vue/components/NcActionCheckbox'
  import Plus from '@icons/Plus.vue'
  import Refresh from '@icons/Refresh.vue'
  import Youtube from '@icons/Youtube.vue'
  import OpenInNew from '@icons/OpenInNew.vue'
  import Delete from '@icons/Delete.vue'
  import AlertCircleOutline from '@icons/AlertCircleOutline.vue'
  import { axios } from '@/axios'
  import { useLoader } from '@/composables/useLoader'
  import playback, { type Playable } from '@/composables/usePlayback'
  import Page from '@/components/Page.vue'
  import YouTubeVideoItem from '@/components/media/YouTubeVideoItem.vue'
  import type { YouTubeChannel, YouTubeVideo } from '@/models/media'
  import SortMenu from '@/components/SortMenu.vue'
  import { useSort } from '@/composables/useSort'
  import { byNumber, byText, thenBy } from '@/utils/sorting'

  // A video added by link has no publish date from a feed; when it was added stands in
  const newest = thenBy(
    byNumber((video: YouTubeVideo) => video.published ?? video.added, true),
    byNumber((video) => video.id, true),
  )

  /** Links that name a channel rather than a video */
  const CHANNEL_LINK =
    /(^@[\w.-]+$|\/@|\/channel\/|\/c\/|\/user\/|feeds\/videos\.xml|^UC[\w-]{22}$)/

  const messageOf = (err: unknown, fallback: string) => {
    const response = (err as { response?: { status?: number; data?: { message?: string } } })
      .response
    return response?.status === 400 && response.data?.message ? response.data.message : fallback
  }

  export default defineComponent({
    name: 'YouTubeView',
    components: {
      PlayShuffleButtons,
      SelectableItem,
      SortMenu,
      Page,
      NcButton,
      NcTextField,
      NcLoadingIcon,
      NcEmptyContent,
      NcActions,
      NcActionButton,
      NcActionLink,
      NcActionCheckbox,
      Plus,
      Refresh,
      Youtube,
      OpenInNew,
      Delete,
      AlertCircleOutline,
      YouTubeVideoItem,
    },
    setup() {
      const videos = ref<YouTubeVideo[]>([])
      const channels = ref<YouTubeChannel[]>([])
      const loadVideos = async () => {
        const res = await axios.get('/youtube')
        videos.value = res.data.videos
      }
      const loader = useLoader(
        async () => {
          const [, res] = await Promise.all([loadVideos(), axios.get('/youtube/channels')])
          channels.value = res.data.channels
        },
        { label: 'YouTube videos' },
      )

      const link = ref('')
      const adding = ref(false)
      const addError = ref('')
      const isChannelLink = computed(() => CHANNEL_LINK.test(link.value.trim()))
      const add = async () => {
        const url = link.value.trim()
        if (!url) return
        adding.value = true
        addError.value = ''
        try {
          if (isChannelLink.value) {
            const res = await axios.post('/youtube/channels', { url })
            const channel: YouTubeChannel = res.data
            if (!channels.value.some((c) => c.id === channel.id)) {
              channels.value = [...channels.value, channel].sort((a, b) =>
                (a.title ?? '').localeCompare(b.title ?? ''),
              )
            }
            await loadVideos()
            selectedChannel.value = channel.id
            showSuccess(
              t(
                'jukebox',
                'Following {channel}',
                { channel: channel.title ?? channel.channelId },
                { escape: false },
              ),
            )
          } else {
            const res = await axios.post('/youtube', { url })
            const video: YouTubeVideo = res.data
            videos.value = [video, ...videos.value.filter((v) => v.id !== video.id)]
            showSuccess(
              t(
                'jukebox',
                'Added “{title}”',
                { title: video.title ?? video.videoId },
                { escape: false },
              ),
            )
          }
          link.value = ''
        } catch (err) {
          addError.value = messageOf(
            err,
            isChannelLink.value
              ? t('jukebox', 'Couldn’t follow the channel')
              : t('jukebox', 'Couldn’t add the video'),
          )
        } finally {
          adding.value = false
        }
      }

      const refreshing = ref(false)
      const refresh = async () => {
        refreshing.value = true
        try {
          const res = await axios.post('/youtube/channels/refresh')
          const added: number = res.data.added
          await loader.reload()
          showSuccess(
            added
              ? n('jukebox', '%n new video', '%n new videos', added)
              : t('jukebox', 'No new videos'),
          )
        } catch {
          showError(t('jukebox', 'Couldn’t check the channels'))
        } finally {
          refreshing.value = false
        }
      }

      // Notifications about a channel's new videos are opt-in
      const setNotify = async (channel: YouTubeChannel, notify: boolean) => {
        channel.notifyNewVideos = notify
        try {
          await axios.put(`/youtube/channels/${channel.id}`, { notifyNewVideos: notify })
        } catch (err) {
          console.error('Failed to change channel notifications:', err)
          channel.notifyNewVideos = !notify
          showError(t('jukebox', 'Couldn’t change the notifications for this channel'))
        }
      }

      const unfollow = async (channel: YouTubeChannel) => {
        try {
          await axios.delete(`/youtube/channels/${channel.id}`)
          channels.value = channels.value.filter((c) => c.id !== channel.id)
          if (selectedChannel.value === channel.id) selectedChannel.value = null
          await loadVideos()
        } catch {
          showError(t('jukebox', 'Couldn’t unfollow the channel'))
        }
      }

      const remove = async (video: YouTubeVideo) => {
        try {
          await axios.delete(`/youtube/${video.id}`)
          videos.value = videos.value.filter((v) => v.id !== video.id)
          const index = playback.queue.value.findIndex(
            (item) => item.type === 'youtube' && item.id === video.id,
          )
          if (index !== -1 && index !== playback.currentIndex.value) playback.removeAt(index)
        } catch {
          showError(t('jukebox', 'Couldn’t remove the video'))
        }
      }

      const selectedChannel = ref<number | null>(null)
      const selectedTitle = computed(() => {
        const channel = channels.value.find((c) => c.id === selectedChannel.value)
        return channel ? (channel.title ?? channel.channelId) : null
      })
      const sort = useSort<YouTubeVideo>('sort_youtube', [
        { value: 'newest', label: t('jukebox', 'Newest first'), compare: newest },
        {
          value: 'added',
          label: t('jukebox', 'Recently added'),
          compare: thenBy(
            byNumber((video) => video.added, true),
            byNumber((video) => video.id, true),
          ),
        },
        {
          value: 'title',
          label: t('jukebox', 'Title'),
          compare: thenBy(
            byText((video) => video.title),
            newest,
          ),
        },
        {
          value: 'channel',
          label: t('jukebox', 'Channel'),
          compare: thenBy(
            byText((video) => video.channelName),
            newest,
          ),
        },
      ])
      const shown = computed(() =>
        sort.apply(
          selectedChannel.value === null
            ? videos.value
            : videos.value.filter((v) => v.channel === selectedChannel.value),
        ),
      )
      const isNew = (video: YouTubeVideo) => video.channel !== null && video.watchedAt === null
      const newCount = (channelId: number) =>
        videos.value.filter((v) => v.channel === channelId && isNew(v)).length

      // Started and not finished, the most recently watched first
      const inProgress = computed(() =>
        selectedChannel.value !== null
          ? []
          : videos.value
              .filter((v) => (v.position ?? 0) > 0)
              .sort((a, b) => (b.watchedAt ?? 0) - (a.watchedAt ?? 0))
              .slice(0, 12),
      )

      const selection = useSelection(
        () => shown.value,
        (video: YouTubeVideo) => String(video.id),
      )
      registerSelection(
        selection,
        computed((): SelectionAction<YouTubeVideo>[] => [
          ...queueActions((video: YouTubeVideo) => ({ type: 'youtube' as const, ...video })),
          playlistAction((video: YouTubeVideo) => ({ type: 'youtube' as const, id: video.id })),
          {
            id: 'remove',
            label: t('jukebox', 'Remove'),
            icon: markRaw(DeleteIcon),
            danger: true,
            run: (items: YouTubeVideo[]) =>
              forEachItem(items, async (video) => {
                await axios.delete(`/youtube/${video.id}`)
                videos.value = videos.value.filter((v) => v.id !== video.id)
                const index = playback.queue.value.findIndex(
                  (item) => item.type === 'youtube' && item.id === video.id,
                )
                if (index !== -1 && index !== playback.currentIndex.value) playback.removeAt(index)
              }),
          },
        ]),
      )

      // Everything the page lists, in its order, for Play all and Shuffle all
      const playAll = computed(() => shown.value.map((v): Playable => ({ type: 'youtube', ...v })))

      return {
        playAll,
        selection,
        sort,
        t,
        videos,
        channels,
        loader,
        errorMessage: t('jukebox', 'Couldn’t load your YouTube videos'),
        link,
        adding,
        addError,
        isChannelLink,
        add,
        refreshing,
        refresh,
        unfollow,
        setNotify,
        remove,
        selectedChannel,
        selectedTitle,
        shown,
        newCount,
        inProgress,
      }
    },
  })
</script>

<style scoped lang="scss">
  .add-form {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    gap: 0.5rem;
    padding: 0 1rem;
    max-width: 52rem;

    .add-form__field {
      flex: 1 1 20rem;
    }

    // Lines the buttons up with the field, not its helper text
    > .button-vue {
      flex-shrink: 0;
      margin-top: 6px;
    }
  }

  h4 {
    margin: 1rem 1rem 0;
  }

  .channels {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem 0.5rem;
    padding: 0.5rem 1rem 0;
    list-style: none;
  }

  .channel {
    display: flex;
    align-items: center;
  }

  .channel__avatar {
    width: 24px;
    height: 24px;
    border-radius: 50%;
    object-fit: cover;
  }

  .channel__new {
    margin-inline-start: 0.25rem;
    padding: 0 0.4rem;
    border-radius: var(--border-radius-pill);
    background: var(--color-primary-element-light);
    color: var(--color-primary-element-light-text);
    font-size: 0.8em;
  }

  .video-gallery {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
    gap: 0.5rem;
    padding: 0.5rem;
  }
</style>
