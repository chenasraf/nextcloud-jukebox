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
    <template #title-actions><PlayShuffleButtons :items="playAll" /></template>

    <div v-if="podcast" class="podcast-info">
      <img v-if="podcast.image" :src="podcast.image" alt="Podcast cover" class="cover" />
      <div v-else class="cover cover--empty"><Podcast :size="56" /></div>

      <div class="meta">
        <div class="title-row">
          <h2>{{ podcast.title }}</h2>
          <NcButton
            variant="tertiary"
            :aria-label="favoriteLabel"
            :title="favoriteLabel"
            :aria-pressed="podcast.favorited"
            @click="setPodcastFavorite(podcast, !podcast.favorited)">
            <template #icon>
              <Star v-if="podcast.favorited" :size="20" class="star--on" />
              <StarOutline v-else :size="20" />
            </template>
          </NcButton>
          <NcButton
            variant="tertiary"
            :aria-label="notifyLabel"
            :title="notifyLabel"
            :aria-pressed="podcast.notify_new_episodes"
            @click="setPodcastNotify(podcast, !podcast.notify_new_episodes)">
            <template #icon>
              <Bell v-if="podcast.notify_new_episodes" :size="20" />
              <BellOutline v-else :size="20" />
            </template>
          </NcButton>
        </div>
        <p v-if="podcast.author">By {{ podcast.author }}</p>
        <p v-if="podcast.description" class="description">{{ htmlToText(podcast.description) }}</p>
        <p v-if="podcast.groups?.length" class="groups muted">
          <TagMultipleOutline :size="16" />
          {{ podcast.groups.join(', ') }}
        </p>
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
          <NcButton variant="tertiary" @click="settingsOpen = true">
            <template #icon><CogOutline :size="20" /></template>
            {{ t('jukebox', 'Settings') }}
          </NcButton>
          <NcButton variant="tertiary" @click="editingGroups = true">
            <template #icon><TagMultipleOutline :size="20" /></template>
            {{ t('jukebox', 'Groups…') }}
          </NcButton>
          <NcButton variant="tertiary" @click="unsubscribeHere">
            <template #icon><Delete :size="20" /></template>
            {{ t('jukebox', 'Unsubscribe') }}
          </NcButton>
        </div>
      </div>
    </div>

    <GroupsDialog
      v-if="podcast && editingGroups"
      :title="t('jukebox', 'Groups for {title}', { title: podcast.title || '' }, { escape: false })"
      :hint="
        t(
          'jukebox',
          'Put the podcast in groups of your own to find it quickly. Type a name to make a new one.',
        )
      "
      :placeholder="t('jukebox', 'Morning, News, Tech…')"
      :groups="podcast.groups ?? []"
      :all-groups="allGroups"
      :save="podcastGroupsSaver(podcast)"
      @close="editingGroups = false" />

    <NcNoteCard v-if="podcast?.last_fetch_error" type="warning">
      <p>{{ feedErrorText(podcast.last_fetch_error_reason) }}</p>
      <details class="fetch-error-details">
        <summary>{{ t('jukebox', 'Details') }}</summary>
        <code>{{ podcast.last_fetch_error }}</code>
      </details>
    </NcNoteCard>

    <div v-if="podcast" class="episode-order">
      <span class="order-buttons">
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
      </span>
      <NcCheckboxRadioSwitch
        class="hide-played"
        type="switch"
        :model-value="podcast.hide_played"
        @update:model-value="setHidePlayed($event)">
        {{ t('jukebox', 'Hide played') }}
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

    <NcNoteCard v-else-if="episodes.length && !shownEpisodes.length" type="info">
      <p>
        {{
          n('jukebox', 'The %n episode is played.', 'All %n episodes are played.', episodes.length)
        }}
      </p>
      <NcButton @click="setHidePlayed(false)">{{ t('jukebox', 'Show them') }}</NcButton>
    </NcNoteCard>

    <div v-else-if="episodes.length">
      <SelectableItem
        v-for="ep in shownEpisodes"
        :key="ep.id"
        :selection="selection"
        :item-key="String(ep.id)">
        <PodcastEpisodeListItem
          :episode="ep"
          :cover="podcast?.image ?? undefined"
          markable
          :downloading="downloading.has(ep.id)"
          @play="handlePlay(ep)"
          @mark="markPlayed"
          @download="setDownloaded" />
      </SelectableItem>
    </div>

    <NcDialog
      v-if="podcast"
      v-model:open="settingsOpen"
      :name="
        t('jukebox', 'Settings for {podcast}', { podcast: podcast.title ?? '' }, { escape: false })
      "
      size="normal">
      <div class="podcast-settings">
        <NcCheckboxRadioSwitch
          type="switch"
          :model-value="podcast.notify_new_episodes"
          @update:model-value="saveSetting({ notifyNewEpisodes: $event })">
          {{ t('jukebox', 'Notify me of new episodes') }}
        </NcCheckboxRadioSwitch>
        <p class="hint">{{
          t('jukebox', 'A Nextcloud notification when an episode comes out.')
        }}</p>

        <NcCheckboxRadioSwitch
          type="switch"
          :model-value="podcast.auto_download"
          @update:model-value="saveSetting({ autoDownload: $event })">
          {{ t('jukebox', 'Download new episodes automatically') }}
        </NcCheckboxRadioSwitch>
        <p class="hint">
          {{
            t(
              'jukebox',
              'Episodes published from now on are saved to your podcast folder as they come out.',
            )
          }}
        </p>

        <NcSelect
          :model-value="keepOptions.find((o) => o.value === podcast!.keep_latest)"
          :options="keepOptions"
          :input-label="t('jukebox', 'Keep downloads')"
          :clearable="false"
          @update:model-value="saveSetting({ keepLatest: $event.value })" />
        <p class="hint">
          {{
            t(
              'jukebox',
              'Played episodes past the newest ones you keep are removed from your files.',
            )
          }}
        </p>

        <NcSelect
          :model-value="skipOptions.find((o) => o.value === podcast!.skip_intro) ?? skipOptions[0]"
          :options="skipOptions"
          :input-label="t('jukebox', 'Skip the intro')"
          :clearable="false"
          @update:model-value="saveSetting({ skipIntro: $event.value })" />
        <p class="hint">
          {{ t('jukebox', 'Episodes you haven’t started begin this far in.') }}
        </p>
      </div>
    </NcDialog>

    <NcEmptyContent
      v-else-if="podcast"
      :name="t('jukebox', 'No episodes yet')"
      :description="t('jukebox', 'New episodes are checked for every hour.')">
      <template #icon><Podcast /></template>
    </NcEmptyContent>
  </Page>
</template>

<script lang="ts">
  import PlayShuffleButtons from '@/components/PlayShuffleButtons.vue'
  import { usePendingEpisodes } from '@/composables/usePendingEpisodes'
  import { computed, defineComponent, markRaw, ref } from 'vue'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection, type SelectionAction } from '@/composables/useSelection'
  import { forEachItem, playlistAction, queueActions } from '@/utils/selectionActions'
  import CheckIcon from '@icons/Check.vue'
  import UndoIcon from '@icons/Undo.vue'
  import DownloadOutlineIcon from '@icons/DownloadOutline.vue'
  import DownloadOffOutlineIcon from '@icons/DownloadOffOutline.vue'
  import { useLoader } from '@/composables/useLoader'
  import { usePodcastCache } from '@/composables/usePodcastCache'
  import { useRoute, useRouter } from 'vue-router'
  import { unsubscribe } from '@/composables/useUnsubscribe'
  import Delete from '@icons/Delete.vue'
  import Star from '@icons/Star.vue'
  import StarOutline from '@icons/StarOutline.vue'
  import TagMultipleOutline from '@icons/TagMultipleOutline.vue'
  import GroupsDialog from '@/components/GroupsDialog.vue'
  import {
    podcastGroupsSaver,
    setPodcastFavorite,
    setPodcastNotify,
    usePodcastGroups,
  } from '@/composables/usePodcastFavorites'
  import Bell from '@icons/Bell.vue'
  import BellOutline from '@icons/BellOutline.vue'
  import { n, t } from '@nextcloud/l10n'
  import { showError } from '@nextcloud/dialogs'
  import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
  import { axios } from '@/axios'
  import Page from '@/components/Page.vue'
  import LoadingPlaceholder from '@/components/LoadingPlaceholder.vue'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
  import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import NcDialog from '@nextcloud/vue/components/NcDialog'
  import NcSelect from '@nextcloud/vue/components/NcSelect'
  import CogOutline from '@icons/CogOutline.vue'
  import Refresh from '@icons/Refresh.vue'
  import PodcastEpisodeListItem from '@/components/media/PodcastEpisodeListItem.vue'
  import Podcast from '@icons/Podcast.vue'
  import playback, { podcastEpisodeToPlayable } from '@/composables/usePlayback'
  import type { EpisodeOrder, PodcastSubscription, PodcastEpisode } from '@/models/media'
  import { htmlToText } from '@/utils/text'
  import { feedErrorText } from '@/utils/feedErrors'
  import { formatRelativeTime } from '@/utils/time'

  const byDate = (order: EpisodeOrder) => (a: PodcastEpisode, b: PodcastEpisode) => {
    const diff = new Date(a.pub_date || 0).getTime() - new Date(b.pub_date || 0).getTime()
    return order === 'oldest' ? diff : -diff
  }

  export default defineComponent({
    name: 'PodcastView',
    components: {
      PlayShuffleButtons,
      SelectableItem,
      NcLoadingIcon,
      NcDialog,
      NcSelect,
      CogOutline,
      Delete,
      Star,
      StarOutline,
      Bell,
      BellOutline,
      TagMultipleOutline,
      GroupsDialog,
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
      const router = useRouter()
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

      // Played episodes can stay out of the way, as each podcast is set
      const shownEpisodes = computed(() =>
        podcast.value?.hide_played ? episodes.value.filter((ep) => !ep.played) : episodes.value,
      )
      const setHidePlayed = async (hide: boolean) => {
        const current = podcast.value
        if (!current || current.hide_played === hide) return
        current.hide_played = hide
        try {
          await axios.put(`/podcasts/subscriptions/${current.id}`, { hidePlayed: hide })
        } catch (err) {
          console.error('Failed to save hide played:', err)
          current.hide_played = !hide
          showError(t('jukebox', 'Couldn’t save the setting'))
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

      // The episodes the mark will change, as the server works them out
      const affected = (episode: PodcastEpisode, played: boolean, upToHere: boolean) => {
        if (!upToHere || episode.pub_date === null) return [episode.id]
        const until = Date.parse(episode.pub_date)
        return episodes.value
          .filter(
            (ep) =>
              ep.id === episode.id ||
              (ep.played !== played && ep.pub_date !== null && Date.parse(ep.pub_date) <= until),
          )
          .map((ep) => ep.id)
      }

      const { whilePending } = usePendingEpisodes()
      const markPlayed = async (episode: PodcastEpisode, played: boolean, upToHere: boolean) => {
        try {
          const res = await whilePending(affected(episode, played, upToHere), () =>
            axios.post(`/podcasts/episodes/${episode.id}/played`, { played, upToHere }),
          )
          const changed = new Set<number>(res.data.changed)
          for (const ep of episodes.value) {
            if (changed.has(ep.id)) {
              ep.played = played
              // The server starts an unplayed one over
              if (!played) ep.position = 0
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

      const settingsOpen = ref(false)
      const keepOptions = [
        { value: 0, label: t('jukebox', 'All of them') },
        ...[1, 3, 5, 10].map((value) => ({
          value,
          label: n('jukebox', 'The newest episode', 'The newest %n episodes', value),
        })),
      ]
      const skipOptions = [
        { value: 0, label: t('jukebox', 'Don’t skip') },
        ...[10, 15, 30, 45, 60, 90, 120].map((value) => ({
          value,
          label: n('jukebox', 'The first %n second', 'The first %n seconds', value),
        })),
      ]
      const saveSetting = async (change: {
        autoDownload?: boolean
        notifyNewEpisodes?: boolean
        keepLatest?: number
        skipIntro?: number
      }) => {
        const current = podcast.value
        if (!current) return
        try {
          const res = await axios.put(`/podcasts/subscriptions/${current.id}`, change)
          podcast.value = { ...current, ...res.data }
        } catch (err) {
          console.error('Failed to save podcast settings:', err)
          showError(t('jukebox', 'Couldn’t save the setting'))
        }
      }

      // Episodes being downloaded right now; a download can take a while
      const downloading = ref(new Set<number>())
      const setDownloaded = async (episode: PodcastEpisode, keep: boolean) => {
        if (keep) downloading.value.add(episode.id)
        try {
          const res = keep
            ? await axios.post(`/podcasts/episodes/${episode.id}/download`)
            : await axios.delete(`/podcasts/episodes/${episode.id}/download`)
          episode.downloaded = res.data.downloaded
        } catch (err) {
          console.error('Failed to change the download:', err)
          showError(
            keep
              ? t('jukebox', 'Couldn’t download the episode')
              : t('jukebox', 'Couldn’t remove the download'),
          )
        } finally {
          downloading.value.delete(episode.id)
        }
      }

      // Several episodes at once: each request on its own, one error for all
      const selection = useSelection(
        () => shownEpisodes.value,
        (ep) => String(ep.id),
      )
      const markAll = (played: boolean) => (items: PodcastEpisode[]) =>
        forEachItem(items, async (episode) => {
          await axios.post(`/podcasts/episodes/${episode.id}/played`, { played, upToHere: false })
          episode.played = played
        })
      const downloadAll = (keep: boolean) => (items: PodcastEpisode[]) =>
        forEachItem(items, async (episode) => {
          if (keep) downloading.value.add(episode.id)
          try {
            const res = keep
              ? await axios.post(`/podcasts/episodes/${episode.id}/download`)
              : await axios.delete(`/podcasts/episodes/${episode.id}/download`)
            episode.downloaded = res.data.downloaded
          } finally {
            downloading.value.delete(episode.id)
          }
        })
      registerSelection(
        selection,
        computed(() => {
          const items = selection.items.value
          const actions: SelectionAction<PodcastEpisode>[] = [
            ...queueActions(podcastEpisodeToPlayable),
            playlistAction((ep: PodcastEpisode) => ({ type: 'podcast' as const, id: ep.id })),
          ]
          if (items.some((ep) => !ep.played)) {
            actions.push({
              id: 'played',
              label: t('jukebox', 'Mark as played'),
              icon: markRaw(CheckIcon),
              run: (eps) => markAll(true)(eps.filter((ep) => !ep.played)),
            })
          }
          if (items.some((ep) => ep.played)) {
            actions.push({
              id: 'unplayed',
              label: t('jukebox', 'Mark as unplayed'),
              icon: markRaw(UndoIcon),
              run: (eps) => markAll(false)(eps.filter((ep) => ep.played)),
            })
          }
          if (items.some((ep) => !ep.downloaded)) {
            actions.push({
              id: 'download',
              label: t('jukebox', 'Download'),
              icon: markRaw(DownloadOutlineIcon),
              run: (eps) => downloadAll(true)(eps.filter((ep) => !ep.downloaded)),
            })
          }
          if (items.some((ep) => ep.downloaded)) {
            actions.push({
              id: 'remove-download',
              label: t('jukebox', 'Remove download'),
              icon: markRaw(DownloadOffOutlineIcon),
              run: (eps) => downloadAll(false)(eps.filter((ep) => ep.downloaded)),
            })
          }
          return actions
        }),
      )

      const handlePlay = (episode: PodcastEpisode) => {
        overwriteQueue([podcastEpisodeToPlayable(episode)], 0)
      }

      const unsubscribeHere = async () => {
        if (podcast.value && (await unsubscribe(podcast.value))) router.push('/podcasts')
      }

      const editingGroups = ref(false)
      const allGroups = usePodcastGroups()
      const notifyLabel = computed(() =>
        podcast.value?.notify_new_episodes
          ? t('jukebox', 'Stop notifying about new episodes')
          : t('jukebox', 'Notify me about new episodes'),
      )
      const favoriteLabel = computed(() =>
        podcast.value?.favorited
          ? t('jukebox', 'Remove from favorites')
          : t('jukebox', 'Add to favorites'),
      )

      // Everything the page lists, in its order, for Play all and Shuffle all
      const playAll = computed(() => shownEpisodes.value.map(podcastEpisodeToPlayable))

      return {
        feedErrorText,
        playAll,
        editingGroups,
        allGroups,
        favoriteLabel,
        notifyLabel,
        setPodcastNotify,
        podcastGroupsSaver,
        setPodcastFavorite,
        unsubscribeHere,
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
        settingsOpen,
        keepOptions,
        skipOptions,
        saveSetting,
        shownEpisodes,
        setHidePlayed,
        selection,
        n,
        downloading,
        setDownloaded,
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
  .fetch-error-details {
    margin-top: 0.25rem;
    color: var(--color-text-maxcontrast);

    summary {
      cursor: pointer;
    }

    code {
      display: block;
      white-space: pre-wrap;
      word-break: break-word;
      font-size: 0.85em;
    }
  }

  .freshness {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
    margin-top: 0.25em;
  }

  .muted {
    color: var(--color-text-maxcontrast);
  }

  .podcast-settings {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    padding-bottom: 1rem;

    .hint {
      color: var(--color-text-maxcontrast);
      margin-bottom: 0.75rem;
    }
  }

  .episode-order {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem 1.5rem;
    margin-bottom: 1em;
  }

  // The order choices are one set of buttons, with no gap between them
  .order-buttons {
    display: flex;
  }

  .section-error p {
    margin-bottom: 0.5rem;
  }

  .podcast-info {
    display: flex;
    align-items: center;
    margin-bottom: 1em;

    .cover {
      flex-shrink: 0;
      width: 100px;
      height: 100px;
      object-fit: cover;
      margin-right: 1em;
      border-radius: var(--border-radius-large);

      &--empty {
        display: flex;
        align-items: center;
        justify-content: center;
        background-color: var(--color-background-dark);
        color: var(--color-text-maxcontrast);
      }
    }

    .meta {
      .title-row {
        display: flex;
        align-items: center;
        gap: 0.25rem;
      }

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

      .groups {
        display: flex;
        align-items: center;
        gap: 0.25rem;
      }
    }

    .star--on {
      color: var(--color-warning-text, var(--color-warning));
    }
  }
</style>
