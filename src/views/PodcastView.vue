<template>
  <Page
    placeholder="detail"
    :loader="loader"
    :error-message="errorMessage"
    back-to="/podcasts"
    :back-label="backLabel">
    <template #title>
      {{ podcast?.title || 'Podcast' }}
    </template>

    <div v-if="podcast" class="podcast-info">
      <img v-if="podcast.image" :src="podcast.image" alt="Podcast cover" class="cover" />
      <Podcast v-else :size="100" />

      <div class="meta">
        <h2>{{ podcast.title }}</h2>
        <p v-if="podcast.author">By {{ podcast.author }}</p>
        <p v-if="podcast.description" class="description">{{ htmlToText(podcast.description) }}</p>
        <div class="freshness">
          <span class="muted">
            {{
              podcast.last_fetched_at
                ? t(
                    'jukebox',
                    'Updated {when}',
                    { when: formatRelativeTime(podcast.last_fetched_at) },
                    { escape: false },
                  )
                : t('jukebox', 'Not checked for episodes yet')
            }}
          </span>
          <NcButton variant="tertiary" :disabled="refreshing" @click="refresh">
            <template #icon>
              <NcLoadingIcon v-if="refreshing" :size="20" />
              <Refresh v-else :size="20" />
            </template>
            {{ t('jukebox', 'Refresh') }}
          </NcButton>
        </div>
      </div>
    </div>

    <NcNoteCard v-if="podcast?.last_fetch_error" type="warning">
      {{
        t(
          'jukebox',
          'The feed couldn’t be checked: {error}',
          { error: podcast.last_fetch_error },
          { escape: false },
        )
      }}
    </NcNoteCard>

    <div v-if="podcast" class="episode-order">
      <NcCheckboxRadioSwitch
        v-for="option in orderOptions"
        :key="option.value"
        :model-value="podcast.episode_order"
        :value="option.value"
        name="episode-order"
        type="radio"
        button-variant
        button-variant-grouped="horizontal"
        @update:model-value="setOrder(option.value)">
        {{ option.label }}
      </NcCheckboxRadioSwitch>
    </div>

    <NcNoteCard v-if="episodesLoader.failed" type="error" class="section-error">
      <p>{{ t('jukebox', 'Couldn’t load the episodes.') }}</p>
      <NcButton @click="episodesLoader.reload">
        <template #icon><Refresh :size="20" /></template>
        {{ t('jukebox', 'Try again') }}
      </NcButton>
    </NcNoteCard>

    <LoadingPlaceholder v-else-if="episodesLoader.loading && !episodes.length" variant="row" />

    <div v-else-if="episodes.length">
      <PodcastEpisodeListItem
        v-for="ep in episodes"
        :key="ep.id"
        :episode="ep"
        :cover="podcast?.image ?? undefined"
        markable
        @play="handlePlay(ep)"
        @mark="markPlayed" />
    </div>

    <NcEmptyContent
      v-else-if="podcast"
      :name="t('jukebox', 'No episodes yet')"
      :description="t('jukebox', 'New episodes are checked for every hour.')">
      <template #icon><Podcast /></template>
    </NcEmptyContent>
  </Page>
</template>

<script lang="ts">
  import { computed, defineComponent, ref } from 'vue'
  import { useLoader } from '@/composables/useLoader'
  import { usePodcastCache } from '@/composables/usePodcastCache'
  import { useRoute } from 'vue-router'
  import { t } from '@nextcloud/l10n'
  import { showError } from '@nextcloud/dialogs'
  import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
  import { axios } from '@/axios'
  import Page from '@/components/Page.vue'
  import LoadingPlaceholder from '@/components/LoadingPlaceholder.vue'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
  import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import Refresh from '@icons/Refresh.vue'
  import PodcastEpisodeListItem from '@/components/media/PodcastEpisodeListItem.vue'
  import Podcast from '@icons/Podcast.vue'
  import playback, { podcastEpisodeToPlayable } from '@/composables/usePlayback'
  import type { EpisodeOrder, PodcastSubscription, PodcastEpisode } from '@/models/media'
  import { htmlToText } from '@/utils/text'
  import { formatRelativeTime } from '@/utils/time'

  const byDate = (order: EpisodeOrder) => (a: PodcastEpisode, b: PodcastEpisode) => {
    const diff = new Date(a.pub_date || 0).getTime() - new Date(b.pub_date || 0).getTime()
    return order === 'oldest' ? diff : -diff
  }

  export default defineComponent({
    name: 'PodcastView',
    components: {
      NcLoadingIcon,
      LoadingPlaceholder,
      NcButton,
      NcNoteCard,
      Refresh,
      NcEmptyContent,
      NcCheckboxRadioSwitch,
      Page,
      PodcastEpisodeListItem,
      Podcast,
    },
    setup() {
      const route = useRoute()
      const podcastId = Number(route.params.id)

      // Shown straight from the session cache on a return visit, then refreshed quietly
      const cache = usePodcastCache()
      const podcast = computed<PodcastSubscription | null>({
        get: () => cache.podcasts.value[podcastId] ?? null,
        set: (value) => {
          if (value) cache.podcasts.value[podcastId] = value
        },
      })
      const episodes = computed<PodcastEpisode[]>({
        get: () => cache.episodesByPodcast.value[podcastId] ?? [],
        set: (value) => (cache.episodesByPodcast.value[podcastId] = value),
      })
      const { overwriteQueue } = playback

      const orderOptions: { value: EpisodeOrder; label: string }[] = [
        { value: 'newest', label: t('jukebox', 'Newest first') },
        { value: 'oldest', label: t('jukebox', 'Oldest first') },
      ]

      const id = () => decodeURIComponent(route.params.id as string)

      // The header shows as soon as it arrives; the episode list loads alongside it
      const loader = useLoader(
        async () => {
          const res = await axios.get(`/podcasts/subscriptions/${id()}`)
          podcast.value = res.data.subscription
        },
        { label: 'podcast', quiet: () => podcastId in cache.podcasts.value },
      )
      const episodesLoader = useLoader(
        async () => {
          // Already in the podcast's episode order
          const res = await axios.get(`/podcasts/subscriptions/${id()}/episodes`)
          episodes.value = res.data.episodes
        },
        { label: 'episodes', quiet: () => podcastId in cache.episodesByPodcast.value },
      )
      const errorMessage = t('jukebox', 'Couldn’t load this podcast')
      const backLabel = t('jukebox', 'Back to podcasts')

      const setOrder = async (order: EpisodeOrder) => {
        const current = podcast.value
        if (!current || current.episode_order === order) {
          return
        }
        const previous = current.episode_order
        current.episode_order = order
        episodes.value = [...episodes.value].sort(byDate(order))
        try {
          await axios.put(`/podcasts/subscriptions/${current.id}`, { episodeOrder: order })
        } catch (err) {
          console.error('Failed to save episode order:', err)
          current.episode_order = previous
          episodes.value = [...episodes.value].sort(byDate(previous))
          showError(t('jukebox', 'Could not save the episode order'))
        }
      }

      const refreshing = ref(false)
      const refresh = async () => {
        refreshing.value = true
        try {
          const res = await axios.post(`/podcasts/subscriptions/${podcastId}/refresh`)
          podcast.value = res.data.subscription
          episodes.value = res.data.episodes
        } catch (err) {
          console.error('Failed to refresh podcast:', err)
          showError(t('jukebox', 'Couldn’t check for new episodes'))
        } finally {
          refreshing.value = false
        }
      }

      const markPlayed = async (episode: PodcastEpisode, played: boolean, upToHere: boolean) => {
        try {
          const res = await axios.post(`/podcasts/episodes/${episode.id}/played`, {
            played,
            upToHere,
          })
          const changed = new Set<number>(res.data.changed)
          for (const ep of episodes.value) {
            if (changed.has(ep.id)) {
              ep.played = played
            }
          }
        } catch (err) {
          console.error('Failed to mark episode:', err)
          showError(
            played
              ? t('jukebox', 'Couldn’t mark the episode as played')
              : t('jukebox', 'Couldn’t mark the episode as unplayed'),
          )
        }
      }

      const handlePlay = (episode: PodcastEpisode) => {
        overwriteQueue([podcastEpisodeToPlayable(episode)], 0)
      }

      return {
        podcast,
        episodes,
        loader,
        episodesLoader,
        errorMessage,
        backLabel,
        orderOptions,
        setOrder,
        handlePlay,
        markPlayed,
        refresh,
        refreshing,
        formatRelativeTime,
        htmlToText,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .freshness {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-top: 0.25em;
  }

  .muted {
    color: var(--color-text-maxcontrast);
  }

  .episode-order {
    display: flex;
    margin-bottom: 1em;
  }

  .section-error p {
    margin-bottom: 0.5rem;
  }

  .podcast-info {
    display: flex;
    align-items: center;
    margin-bottom: 1em;

    .cover {
      width: 100px;
      height: 100px;
      object-fit: cover;
      margin-right: 1em;
    }

    .meta {
      h2 {
        margin: 0;
        font-size: 1.5em;
      }

      p {
        margin: 0.25em 0;
      }

      .description {
        opacity: 0.7;
        font-style: italic;
      }
    }
  }
</style>
