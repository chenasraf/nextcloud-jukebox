<template>
  <Page placeholder="card" :loader="subscriptionsLoader" :error-message="errorMessage">
    <template #title> Podcasts </template>

    <AddPodcastModal
      v-if="isAddModalOpen"
      @add-subscription="addSubscription"
      @close="isAddModalOpen = false" />

    <NcNoteCard v-if="episodesLoader.failed" type="error" class="section-error">
      <p>{{ t('jukebox', 'Couldn’t load your next episodes.') }}</p>
      <NcButton @click="episodesLoader.reload">
        <template #icon><Refresh :size="20" /></template>
        {{ t('jukebox', 'Try again') }}
      </NcButton>
    </NcNoteCard>

    <!-- Placeholders only on the first load: a refresh keeps the episodes on screen -->
    <div v-else-if="episodesLoader.loading && !nextEpisodes.length" class="recent-episodes">
      <h4>Recently Played / Latest Episodes</h4>
      <LoadingPlaceholder variant="row" :count="3" />
    </div>

    <div v-else-if="nextEpisodes.length">
      <div class="recent-episodes">
        <h4>Recently Played / Latest Episodes</h4>
        <PodcastEpisodeCardItem
          v-for="ep in nextEpisodes"
          :key="ep.id"
          :episode="ep"
          @click="playEpisode(ep)"
          @mark="markPlayed" />
      </div>
    </div>

    <div v-if="subscriptions.length">
      <h4>
        My Podcasts

        <NcButton @click="isAddModalOpen = true">
          <template #icon>
            <Plus />
          </template>
          Add
        </NcButton>
      </h4>
      <div class="podcast-sub-list">
        <PodcastSubscriptionCardItem
          v-for="sub in subscriptions"
          :key="sub.id"
          :subscription="sub"
          @click="openSubscription(sub.id)"
          @remove="removeSubscription(sub)" />
      </div>
    </div>

    <NcEmptyContent
      v-if="!subscriptions.length"
      :name="t('jukebox', 'No podcasts yet')"
      :description="
        t('jukebox', 'Subscribe to a podcast with its feed address, and new episodes show up here.')
      ">
      <template #icon><Podcast /></template>
      <template #action>
        <NcButton variant="primary" @click="isAddModalOpen = true">
          <template #icon><Plus :size="20" /></template>
          {{ t('jukebox', 'Add podcast') }}
        </NcButton>
      </template>
    </NcEmptyContent>
  </Page>
</template>

<script lang="ts">
  import { computed, defineComponent, ref } from 'vue'
  import { usePodcastCache } from '@/composables/usePodcastCache'
  import { axios } from '@/axios'
  import { useLoader } from '@/composables/useLoader'
  import Page from '@/components/Page.vue'
  import LoadingPlaceholder from '@/components/LoadingPlaceholder.vue'
  import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
  import Podcast from '@icons/Podcast.vue'
  import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
  import Refresh from '@icons/Refresh.vue'
  import AddPodcastModal from '@/components/media/AddPodcastModal.vue'
  import PodcastSubscriptionCardItem from '@/components/media/PodcastSubscriptionCardItem.vue'
  import PodcastEpisodeCardItem from '@/components/media/PodcastEpisodeCardItem.vue'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import Plus from '@icons/Plus.vue'
  import type { PodcastSubscription, PodcastEpisode } from '@/models/media'
  import { useGoToPodcast } from '@/utils/routing'
  import playback, { podcastEpisodeToPlayable } from '@/composables/usePlayback'
  import { showConfirmation, showError } from '@nextcloud/dialogs'
  import { t } from '@nextcloud/l10n'

  export default defineComponent({
    name: 'PodcastsView',
    components: {
      LoadingPlaceholder,
      NcEmptyContent,
      Podcast,
      Page,
      NcButton,
      AddPodcastModal,
      PodcastSubscriptionCardItem,
      PodcastEpisodeCardItem,
      Plus,
      NcNoteCard,
      Refresh,
    },
    setup() {
      // Shown straight from the session cache on a return visit, then refreshed quietly
      const cache = usePodcastCache()
      const subscriptions = computed<PodcastSubscription[]>({
        get: () => cache.subscriptions.value ?? [],
        set: (value) => (cache.subscriptions.value = value),
      })
      const nextEpisodes = computed<PodcastEpisode[]>({
        get: () => cache.nextEpisodes.value ?? [],
        set: (value) => (cache.nextEpisodes.value = value),
      })
      const isAddModalOpen = ref(false)
      const goToPodcast = useGoToPodcast()
      const errorMessage = t('jukebox', 'Couldn’t load your podcasts')

      const subscriptionsLoader = useLoader(
        async () => {
          const res = await axios.get('/podcasts/subscriptions')
          subscriptions.value = res.data.subscriptions
        },
        { label: 'subscriptions', quiet: () => cache.subscriptions.value !== null },
      )

      // Loaded on its own so a failure here leaves the subscriptions usable
      const episodesLoader = useLoader(
        async () => {
          const res = await axios.get('/podcasts/next')
          nextEpisodes.value = res.data.episodes ?? []
        },
        { label: 'next episodes', quiet: () => cache.nextEpisodes.value !== null },
      )
      const fetchEpisodes = () => episodesLoader.reload()

      const addSubscription = async (sub: PodcastSubscription) => {
        const index = subscriptions.value.findIndex((s) => s.id === sub.id)
        if (index !== -1) {
          subscriptions.value[index] = sub
        } else {
          subscriptions.value.unshift(sub)
        }
        fetchEpisodes()
      }

      const removeSubscription = async (sub: PodcastSubscription) => {
        const title = sub.title || t('jukebox', 'this podcast')
        const confirmed = await showConfirmation({
          name: t('jukebox', 'Unsubscribe from {title}?', { title }, { escape: false }),
          text: t(
            'jukebox',
            'New episodes stop arriving. Your listening progress is kept if you subscribe again.',
          ),
          labelConfirm: t('jukebox', 'Unsubscribe'),
          labelReject: t('jukebox', 'Cancel'),
          severity: 'warning',
        })
        if (!confirmed) {
          return
        }

        try {
          await axios.delete(`/podcasts/subscriptions/${sub.id}`)
        } catch (err) {
          console.error('Failed to unsubscribe:', err)
          showError(
            t('jukebox', 'Could not unsubscribe from {title}', { title }, { escape: false }),
          )
          return
        }

        subscriptions.value = subscriptions.value.filter((s) => s.id !== sub.id)
        fetchEpisodes()
      }

      // The next episode of that podcast takes its place
      const markPlayed = async (episode: PodcastEpisode, upToHere: boolean) => {
        try {
          await axios.post(`/podcasts/episodes/${episode.id}/played`, { played: true, upToHere })
          fetchEpisodes()
        } catch (err) {
          console.error('Failed to mark episode:', err)
          showError(t('jukebox', 'Couldn’t mark the episode as played'))
        }
      }

      const playEpisode = (episode: PodcastEpisode) => {
        playback.overwriteQueue([podcastEpisodeToPlayable(episode)], 0)
      }

      const openSubscription = (id: number) => {
        goToPodcast(id)
      }

      return {
        subscriptionsLoader,
        episodesLoader,
        errorMessage,
        subscriptions,
        nextEpisodes,
        isAddModalOpen,
        addSubscription,
        removeSubscription,
        openSubscription,
        playEpisode,
        markPlayed,
        t,
      }
    },
  })
</script>

<style scoped>
  .podcast-sub-list {
    display: flex;
    flex-wrap: wrap;
  }

  .recent-episodes {
    margin-top: 2rem;
  }

  .section-error p {
    margin-bottom: 0.5rem;
  }

  h4 {
    display: flex;
    gap: 1rem;
    align-items: center;
  }
</style>
