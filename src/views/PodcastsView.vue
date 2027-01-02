<template>
  <Page placeholder="podcasts" :loader="subscriptionsLoader" :error-message="errorMessage">
    <template #title> Podcasts </template>
    <template v-if="subscriptions.length" #title-actions>
      <SortMenu :sort="sort" />
      <NcActions :aria-label="t('jukebox', 'View options')" :title="t('jukebox', 'View options')">
        <template #icon><ViewSplitVertical :size="20" /></template>
        <NcActionCaption :name="t('jukebox', 'Layout on wide screens')" />
        <NcActionRadio
          name="podcasts-layout"
          value="columns"
          :model-value="layout"
          @update:model-value="setView('podcasts_layout', 'columns')">
          {{ t('jukebox', 'Side by side') }}
        </NcActionRadio>
        <NcActionRadio
          name="podcasts-layout"
          value="stacked"
          :model-value="layout"
          @update:model-value="setView('podcasts_layout', 'stacked')">
          {{ t('jukebox', 'Stacked') }}
        </NcActionRadio>
        <NcActionCaption :name="t('jukebox', 'Order')" />
        <NcActionRadio
          name="podcasts-order"
          value="podcasts-first"
          :model-value="order"
          @update:model-value="setView('podcasts_order', 'podcasts-first')">
          {{ t('jukebox', 'Podcasts first') }}
        </NcActionRadio>
        <NcActionRadio
          name="podcasts-order"
          value="episodes-first"
          :model-value="order"
          @update:model-value="setView('podcasts_order', 'episodes-first')">
          {{ t('jukebox', 'Episodes first') }}
        </NcActionRadio>
      </NcActions>
    </template>

    <GroupsDialog
      v-if="editingGroups"
      :title="
        t('jukebox', 'Groups for {title}', { title: editingGroups.title || '' }, { escape: false })
      "
      :hint="
        t(
          'jukebox',
          'Put the podcast in groups of your own to find it quickly. Type a name to make a new one.',
        )
      "
      :placeholder="t('jukebox', 'Morning, News, Tech…')"
      :groups="editingGroups.groups ?? []"
      :all-groups="allGroups"
      :save="podcastGroupsSaver(editingGroups)"
      @close="editingGroups = null" />

    <AddPodcastModal
      v-if="isAddModalOpen"
      @add-subscription="addSubscription"
      @imported="addImported"
      @close="isAddModalOpen = false" />

    <div v-if="subscriptions.length" class="podcasts-container">
      <div :class="['podcasts-layout', `podcasts-layout--${layout}`, `podcasts-layout--${order}`]">
        <section class="podcasts-section podcasts-section--podcasts">
          <template v-if="favorites.length">
            <h4>{{ t('jukebox', 'Favorites') }}</h4>
            <div class="podcast-sub-list podcast-sub-list--favorites">
              <SelectableItem
                v-for="sub in favorites"
                :key="sub.id"
                :selection="podcastSelection"
                :item-key="String(sub.id)"
                layout="card">
                <PodcastSubscriptionCardItem
                  width="auto"
                  :subscription="sub"
                  @click="openSubscription(sub.id)"
                  @remove="removeSubscription(sub)"
                  @edit-groups="editingGroups = sub" />
              </SelectableItem>
            </div>
          </template>
          <h4>
            {{ t('jukebox', 'My podcasts') }}
            <span class="heading-actions">
              <NcButton @click="isAddModalOpen = true">
                <template #icon>
                  <Plus />
                </template>
                {{ t('jukebox', 'Add') }}
              </NcButton>
              <NcButton variant="tertiary" :disabled="refreshQueued" @click="refreshAll">
                <template #icon><Refresh :size="20" /></template>
                {{ t('jukebox', 'Refresh all') }}
              </NcButton>
              <NcActions :aria-label="t('jukebox', 'More')">
                <NcActionButton close-after-click @click="isAddModalOpen = true">
                  <template #icon><FileUploadOutline :size="20" /></template>
                  {{ t('jukebox', 'Import from a file (OPML)') }}
                </NcActionButton>
                <NcActionLink :href="opmlUrl" download="podcasts.opml">
                  <template #icon><FileDownloadOutline :size="20" /></template>
                  {{ t('jukebox', 'Export to a file (OPML)') }}
                </NcActionLink>
              </NcActions>
            </span>
          </h4>
          <div
            v-if="allGroups.length"
            class="group-filter"
            role="group"
            :aria-label="t('jukebox', 'Show podcasts in')">
            <NcCheckboxRadioSwitch
              v-for="option in groupOptions"
              :key="option.value"
              :model-value="groupFilter"
              :value="option.value"
              name="podcast-group"
              type="radio"
              button-variant
              button-variant-grouped="horizontal"
              @update:model-value="groupFilter = option.value">
              {{ option.label }}
            </NcCheckboxRadioSwitch>
          </div>
          <div class="podcast-sub-list">
            <SelectableItem
              v-for="sub in shownSubscriptions"
              :key="sub.id"
              :selection="podcastSelection"
              :item-key="String(sub.id)"
              layout="card">
              <PodcastSubscriptionCardItem
                width="auto"
                :subscription="sub"
                @click="openSubscription(sub.id)"
                @remove="removeSubscription(sub)"
                @edit-groups="editingGroups = sub" />
            </SelectableItem>
          </div>
        </section>

        <section class="podcasts-section podcasts-section--episodes">
          <NcNoteCard v-if="episodesLoader.failed" type="error" class="section-error">
            <p>{{ t('jukebox', 'Couldn’t load your next episodes.') }}</p>
            <NcButton @click="episodesLoader.reload">
              <template #icon><Refresh :size="20" /></template>
              {{ t('jukebox', 'Try again') }}
            </NcButton>
          </NcNoteCard>

          <!-- Placeholders only on the first load: a refresh keeps the episodes on screen -->
          <template v-else-if="episodesLoader.loading && !nextEpisodes.length">
            <h4>{{ t('jukebox', 'Up next') }}</h4>
            <LoadingPlaceholder variant="row" :count="3" />
          </template>

          <template v-else>
            <template v-if="continueListening.length">
              <h4>{{ t('jukebox', 'Continue listening') }}</h4>
              <SelectableItem
                v-for="ep in continueListening"
                :key="ep.id"
                :selection="episodeSelection"
                :item-key="String(ep.id)"
                layout="card">
                <PodcastEpisodeCardItem :episode="ep" @click="playEpisode(ep)" @mark="markPlayed" />
              </SelectableItem>
            </template>
            <template v-if="upNext.length">
              <h4>{{ t('jukebox', 'Up next') }}</h4>
              <SelectableItem
                v-for="ep in upNext"
                :key="ep.id"
                :selection="episodeSelection"
                :item-key="String(ep.id)"
                layout="card">
                <PodcastEpisodeCardItem :episode="ep" @click="playEpisode(ep)" @mark="markPlayed" />
              </SelectableItem>
            </template>
          </template>
        </section>
      </div>
    </div>

    <NcEmptyContent
      v-else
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
  import { usePendingEpisodes } from '@/composables/usePendingEpisodes'
  import { computed, defineComponent, markRaw, onMounted, onUnmounted, ref, watch } from 'vue'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection, type SelectionAction } from '@/composables/useSelection'
  import { forEachItem, playlistAction, queueActions } from '@/utils/selectionActions'
  import { unsubscribeMany } from '@/composables/useUnsubscribe'
  import { setPodcastFavorite, setPodcastNotify } from '@/composables/usePodcastFavorites'
  import CheckIcon from '@icons/Check.vue'
  import StarIcon from '@icons/Star.vue'
  import StarOutlineIcon from '@icons/StarOutline.vue'
  import BellIcon from '@icons/Bell.vue'
  import BellOffOutlineIcon from '@icons/BellOffOutline.vue'
  import DeleteIcon from '@icons/Delete.vue'
  import { usePodcastCache, type PodcastsView } from '@/composables/usePodcastCache'
  import { unsubscribe } from '@/composables/useUnsubscribe'
  import NcActions from '@nextcloud/vue/components/NcActions'
  import NcActionCaption from '@nextcloud/vue/components/NcActionCaption'
  import NcActionRadio from '@nextcloud/vue/components/NcActionRadio'
  import ViewSplitVertical from '@icons/ViewSplitVertical.vue'
  import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
  import GroupsDialog from '@/components/GroupsDialog.vue'
  import { podcastGroupsSaver, usePodcastGroups } from '@/composables/usePodcastFavorites'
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
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'
  import NcActionLink from '@nextcloud/vue/components/NcActionLink'
  import FileUploadOutline from '@icons/FileUploadOutline.vue'
  import FileDownloadOutline from '@icons/FileDownloadOutline.vue'
  import type { PodcastSubscription, PodcastEpisode } from '@/models/media'
  import { useGoToPodcast } from '@/utils/routing'
  import playback, { podcastEpisodeToPlayable } from '@/composables/usePlayback'
  import { showError, showSuccess } from '@nextcloud/dialogs'
  import { t } from '@nextcloud/l10n'
  import SortMenu from '@/components/SortMenu.vue'
  import { useSort } from '@/composables/useSort'
  import { byText, thenBy } from '@/utils/sorting'

  const byTitle = byText((sub: PodcastSubscription) => sub.title)

  export default defineComponent({
    name: 'PodcastsView',
    components: {
      SelectableItem,
      SortMenu,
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
      NcActions,
      NcActionCaption,
      NcActionRadio,
      NcActionButton,
      NcActionLink,
      FileUploadOutline,
      FileDownloadOutline,
      ViewSplitVertical,
      NcCheckboxRadioSwitch,
      GroupsDialog,
    },
    setup() {
      // Shown straight from the session cache on a return visit, then refreshed quietly
      const cache = usePodcastCache()

      // The view choices live in the user's settings; the cache keeps them between visits
      const layout = computed(() => cache.view.value.podcasts_layout)
      const order = computed(() => cache.view.value.podcasts_order)
      onMounted(async () => {
        try {
          const res = await axios.get('/settings')
          cache.view.value = {
            podcasts_layout: res.data.podcasts_layout ?? cache.view.value.podcasts_layout,
            podcasts_order: res.data.podcasts_order ?? cache.view.value.podcasts_order,
          }
        } catch (err) {
          console.error('Failed to load the podcasts view settings:', err)
        }
      })
      const setView = async (key: keyof PodcastsView, value: string) => {
        const previous = cache.view.value
        cache.view.value = { ...previous, [key]: value }
        try {
          await axios.put('/settings', { data: { [key]: value } })
        } catch (err) {
          console.error('Failed to save the podcasts view:', err)
          cache.view.value = previous
          showError(t('jukebox', 'Couldn’t save the view'))
        }
      }
      const subscriptions = computed<PodcastSubscription[]>({
        get: () => cache.subscriptions.value ?? [],
        set: (value) => (cache.subscriptions.value = value),
      })
      const sort = useSort<PodcastSubscription>('sort_podcasts', [
        { value: 'title', label: t('jukebox', 'Title'), compare: byTitle },
        {
          value: 'author',
          label: t('jukebox', 'Author'),
          compare: thenBy(
            byText((sub) => sub.author),
            byTitle,
          ),
        },
      ])
      const sorted = computed(() => sort.apply(subscriptions.value))
      const favorites = computed(() => sorted.value.filter((s) => s.favorited))

      // The listener's own groups, and which one the list is narrowed to ('' for all)
      const groupFilter = ref('')
      const allGroups = usePodcastGroups()
      const groupOptions = computed(() => [
        { value: '', label: t('jukebox', 'All') },
        ...allGroups.value.map((group) => ({ value: group, label: group })),
      ])
      const shownSubscriptions = computed(() =>
        groupFilter.value === ''
          ? sorted.value
          : sorted.value.filter((s) => (s.groups ?? []).includes(groupFilter.value)),
      )
      // A group that's now empty can't stay selected
      watch(allGroups, (groups) => {
        if (groupFilter.value && !groups.includes(groupFilter.value)) groupFilter.value = ''
      })
      const editingGroups = ref<PodcastSubscription | null>(null)

      const nextEpisodes = computed<PodcastEpisode[]>({
        get: () => cache.nextEpisodes.value ?? [],
        set: (value) => (cache.nextEpisodes.value = value),
      })
      // Each podcast offers one next episode, picked in its own episode order; the ones
      // you're partway through lead, most recently played first
      const isInProgress = (ep: PodcastEpisode) => !ep.played && (ep.position ?? 0) > 0
      const continueListening = computed(() =>
        nextEpisodes.value
          .filter(isInProgress)
          .sort((a, b) => (b.last_played_at ?? 0) - (a.last_played_at ?? 0)),
      )
      const upNext = computed(() => nextEpisodes.value.filter((ep) => !isInProgress(ep)))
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

      // Podcasts just added, by hand or from gPodder Sync, fill in as their
      // feeds are read in the background: the page checks back until they have
      const POLL_MS = 10_000
      const POLL_FOR_MS = 10 * 60_000
      let pollTimer: number | undefined
      let pollingSince = 0
      const waitingForFeeds = computed(() =>
        subscriptions.value.some((s) => s.last_fetched_at === null && !s.title),
      )
      const stopPolling = () => {
        window.clearTimeout(pollTimer)
        pollTimer = undefined
      }
      const poll = () => {
        stopPolling()
        if (!waitingForFeeds.value || Date.now() - pollingSince > POLL_FOR_MS) return
        pollTimer = window.setTimeout(async () => {
          await Promise.all([subscriptionsLoader.reload(), episodesLoader.reload()])
          poll()
        }, POLL_MS)
      }
      watch(
        waitingForFeeds,
        (waiting) => {
          if (waiting && pollTimer === undefined) {
            pollingSince = Date.now()
            poll()
          }
        },
        { immediate: true },
      )
      onUnmounted(stopPolling)

      const addSubscription = async (sub: PodcastSubscription) => {
        const index = subscriptions.value.findIndex((s) => s.id === sub.id)
        if (index !== -1) {
          subscriptions.value[index] = sub
        } else {
          subscriptions.value.unshift(sub)
        }
        fetchEpisodes()
      }

      const addImported = (subs: PodcastSubscription[]) => {
        for (const sub of subs) {
          if (!subscriptions.value.some((s) => s.id === sub.id)) subscriptions.value.push(sub)
        }
      }
      const opmlUrl = `${axios.defaults.baseURL}/podcasts/opml`

      const removeSubscription = async (sub: PodcastSubscription) => {
        if (await unsubscribe(sub)) fetchEpisodes()
      }

      // Podcasts, picked from either grid, and episodes are selected apart
      const podcastSelection = useSelection(
        () => sorted.value,
        (sub) => String(sub.id),
      )
      registerSelection(
        podcastSelection,
        computed(() => {
          const items = podcastSelection.items.value
          const actions: SelectionAction<PodcastSubscription>[] = []
          if (items.some((s) => !s.favorited)) {
            actions.push({
              id: 'favorite',
              label: t('jukebox', 'Add to favorites'),
              icon: markRaw(StarIcon),
              run: (subs) =>
                forEachItem(
                  subs.filter((s) => !s.favorited),
                  (s) => setPodcastFavorite(s, true),
                ),
            })
          }
          if (items.some((s) => s.favorited)) {
            actions.push({
              id: 'unfavorite',
              label: t('jukebox', 'Remove from favorites'),
              icon: markRaw(StarOutlineIcon),
              run: (subs) =>
                forEachItem(
                  subs.filter((s) => s.favorited),
                  (s) => setPodcastFavorite(s, false),
                ),
            })
          }
          if (items.some((s) => !s.notify_new_episodes)) {
            actions.push({
              id: 'notify',
              label: t('jukebox', 'Notify about new episodes'),
              icon: markRaw(BellIcon),
              run: (subs) =>
                forEachItem(
                  subs.filter((s) => !s.notify_new_episodes),
                  (s) => setPodcastNotify(s, true),
                ),
            })
          }
          if (items.some((s) => s.notify_new_episodes)) {
            actions.push({
              id: 'mute',
              label: t('jukebox', 'Stop notifying'),
              icon: markRaw(BellOffOutlineIcon),
              run: (subs) =>
                forEachItem(
                  subs.filter((s) => s.notify_new_episodes),
                  (s) => setPodcastNotify(s, false),
                ),
            })
          }
          actions.push({
            id: 'unsubscribe',
            label: t('jukebox', 'Unsubscribe'),
            icon: markRaw(DeleteIcon),
            danger: true,
            run: async (subs) => {
              if ((await unsubscribeMany(subs)).length) fetchEpisodes()
            },
          })
          return actions
        }),
      )

      const episodeSelection = useSelection(
        () => nextEpisodes.value,
        (ep) => String(ep.id),
      )
      registerSelection(
        episodeSelection,
        computed(() => [
          ...queueActions(podcastEpisodeToPlayable),
          playlistAction((ep: PodcastEpisode) => ({ type: 'podcast' as const, id: ep.id })),
          {
            id: 'played',
            label: t('jukebox', 'Mark as played'),
            icon: markRaw(CheckIcon),
            run: async (eps: PodcastEpisode[]) => {
              try {
                await forEachItem(eps, (ep) =>
                  axios.post(`/podcasts/episodes/${ep.id}/played`, {
                    played: true,
                    upToHere: false,
                  }),
                )
              } finally {
                // Each podcast's next episode takes the place of the one played
                await fetchEpisodes()
              }
            },
          },
        ]),
      )

      // The next episode of that podcast takes its place
      // Each podcast shows one episode here, so only that one visibly changes
      const { whilePending } = usePendingEpisodes()
      const markPlayed = async (episode: PodcastEpisode, played: boolean, upToHere: boolean) => {
        try {
          await whilePending([episode.id], async () => {
            await axios.post(`/podcasts/episodes/${episode.id}/played`, { played, upToHere })
            await fetchEpisodes()
          })
        } catch (err) {
          console.error('Failed to mark episode:', err)
          showError(
            played
              ? t('jukebox', 'Couldn’t mark the episode as played')
              : t('jukebox', 'Couldn’t mark the episode as unplayed'),
          )
        }
      }

      // Runs in the background: one check of every feed, which can take a while
      const refreshQueued = ref(false)
      const refreshAll = async () => {
        try {
          await axios.post('/podcasts/refresh')
          refreshQueued.value = true
          showSuccess(
            t(
              'jukebox',
              'Checking your podcasts for new episodes. They show up here within a few minutes.',
            ),
          )
        } catch (err) {
          console.error('Failed to queue the podcast refresh:', err)
          showError(t('jukebox', 'Couldn’t start checking for new episodes'))
        }
      }

      const playEpisode = (episode: PodcastEpisode) => {
        playback.overwriteQueue([podcastEpisodeToPlayable(episode)], 0)
      }

      const openSubscription = (id: number) => {
        goToPodcast(id)
      }

      return {
        sort,
        subscriptionsLoader,
        continueListening,
        upNext,
        layout,
        order,
        setView,
        episodesLoader,
        errorMessage,
        subscriptions,
        favorites,
        podcastSelection,
        episodeSelection,
        groupFilter,
        allGroups,
        groupOptions,
        shownSubscriptions,
        editingGroups,
        podcastGroupsSaver,
        nextEpisodes,
        isAddModalOpen,
        addSubscription,
        addImported,
        opmlUrl,
        removeSubscription,
        openSubscription,
        playEpisode,
        refreshAll,
        refreshQueued,
        markPlayed,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  // As many cards a row as the column has room for
  .podcast-sub-list {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(136px, 1fr));
  }

  .podcast-sub-list--favorites {
    margin-bottom: 1rem;
  }

  // A card's star moves over for the selection checkbox in the same corner
  .podcast-sub-list :deep(.favorite-button) {
    inset-inline-start: 2.75rem;
  }

  .group-filter {
    display: flex;
    flex-wrap: wrap;
    margin-bottom: 0.5rem;
  }

  .section-error p {
    margin-bottom: 0.5rem;
  }

  h4 {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem 1rem;
    align-items: center;
  }

  // The buttons wrap below the heading together, not one at a time
  .heading-actions {
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  // Sized by the content area, so opening the sidebar can collapse it too
  .podcasts-container {
    container-type: inline-size;
  }

  .podcasts-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1.5rem;
  }

  .podcasts-section--podcasts {
    order: 1;
  }

  .podcasts-section--episodes {
    order: 2;
  }

  .podcasts-layout--episodes-first {
    .podcasts-section--podcasts {
      order: 2;
    }

    .podcasts-section--episodes {
      order: 1;
    }
  }

  @container (min-width: 900px) {
    .podcasts-layout--columns {
      grid-template-columns: repeat(2, minmax(0, 1fr));
      align-items: start;
    }
  }
</style>
