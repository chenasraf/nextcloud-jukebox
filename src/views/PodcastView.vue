<template>
  <Page :loader="loader" :error-message="errorMessage" back-to="/podcasts" :back-label="backLabel">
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
      </div>
    </div>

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

    <div v-if="episodes.length">
      <PodcastEpisodeListItem
        v-for="ep in episodes"
        :key="ep.id"
        :episode="ep"
        :cover="podcast?.image ?? undefined"
        @play="handlePlay(ep)" />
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
  import { defineComponent, ref } from 'vue'
  import { useLoader } from '@/composables/useLoader'
  import { useRoute } from 'vue-router'
  import { t } from '@nextcloud/l10n'
  import { showError } from '@nextcloud/dialogs'
  import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
  import { axios } from '@/axios'
  import Page from '@/components/Page.vue'
  import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
  import PodcastEpisodeListItem from '@/components/media/PodcastEpisodeListItem.vue'
  import Podcast from '@icons/Podcast.vue'
  import playback, { podcastEpisodeToPlayable } from '@/composables/usePlayback'
  import type { EpisodeOrder, PodcastSubscription, PodcastEpisode } from '@/models/media'
  import { htmlToText } from '@/utils/text'

  const byDate = (order: EpisodeOrder) => (a: PodcastEpisode, b: PodcastEpisode) => {
    const diff = new Date(a.pub_date || 0).getTime() - new Date(b.pub_date || 0).getTime()
    return order === 'oldest' ? diff : -diff
  }

  export default defineComponent({
    name: 'PodcastView',
    components: {
      NcEmptyContent,
      NcCheckboxRadioSwitch,
      Page,
      PodcastEpisodeListItem,
      Podcast,
    },
    setup() {
      const route = useRoute()
      const podcast = ref<PodcastSubscription | null>(null)
      const episodes = ref<PodcastEpisode[]>([])
      const { overwriteQueue } = playback

      const orderOptions: { value: EpisodeOrder; label: string }[] = [
        { value: 'newest', label: t('jukebox', 'Newest first') },
        { value: 'oldest', label: t('jukebox', 'Oldest first') },
      ]

      const loader = useLoader(
        async () => {
          const id = decodeURIComponent(route.params.id as string)
          const res = await axios.get(`/podcasts/subscriptions/${id}`)
          podcast.value = res.data.subscription

          const epRes = await axios.get(`/podcasts/subscriptions/${id}/episodes`)
          episodes.value = (epRes.data.episodes as PodcastEpisode[]).sort(
            byDate(podcast.value?.episode_order ?? 'newest'),
          )
        },
        { label: 'podcast' },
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

      const handlePlay = (episode: PodcastEpisode) => {
        overwriteQueue([podcastEpisodeToPlayable(episode)], 0)
      }

      return {
        podcast,
        episodes,
        loader,
        errorMessage,
        backLabel,
        orderOptions,
        setOrder,
        handlePlay,
        htmlToText,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .episode-order {
    display: flex;
    margin-bottom: 1em;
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
