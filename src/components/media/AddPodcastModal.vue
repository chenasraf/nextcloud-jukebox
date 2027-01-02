<template>
  <NcDialog
    :name="t('jukebox', 'Add podcast')"
    :buttons="buttons"
    size="large"
    close-on-click-outside
    @closing="$emit('close')">
    <NcTextField
      v-model="query"
      :label="t('jukebox', 'Search podcasts or paste a link')"
      :placeholder="t('jukebox', 'Name, topic or https://…')"
      :error="error !== ''"
      :helper-text="
        error ||
        (isUrl
          ? t(
              'jukebox',
              'Press Add to subscribe. A feed, an Apple Podcasts or Overcast link, or the podcast’s website all work.',
            )
          : '')
      "
      trailing-button-icon="close"
      :show-trailing-button="query !== ''"
      autofocus
      @trailing-button-click="query = ''"
      @update:model-value="error = ''"
      @keydown.enter.prevent="submitFromField"
      @keydown.esc="$emit('close')">
      <template #icon><Magnify :size="20" /></template>
    </NcTextField>

    <template v-if="!isUrl">
      <div class="genres" role="group" :aria-label="t('jukebox', 'Genres')">
        <NcButton
          v-for="genre in genres"
          :key="genre.id"
          :variant="activeGenre?.id === genre.id ? 'primary' : 'secondary'"
          :pressed="activeGenre?.id === genre.id"
          size="small"
          @click="toggleGenre(genre)">
          {{ genre.label }}
        </NcButton>
      </div>

      <h4>{{ resultsTitle }}</h4>

      <div v-if="loading" class="state">
        <NcLoadingIcon :size="32" />
      </div>

      <NcEmptyContent
        v-else-if="failed"
        :name="t('jukebox', 'Couldn’t reach the podcast directory')"
        :description="t('jukebox', 'Try again in a moment, or paste a feed address instead.')">
        <template #icon><AlertCircleOutline /></template>
        <template #action>
          <NcButton @click="load">
            <template #icon><Refresh :size="20" /></template>
            {{ t('jukebox', 'Try again') }}
          </NcButton>
        </template>
      </NcEmptyContent>

      <NcEmptyContent
        v-else-if="!results.length"
        :name="t('jukebox', 'No podcasts found')"
        :description="t('jukebox', 'Try other words, or paste the podcast’s feed address.')">
        <template #icon><MagnifyRemoveOutline /></template>
      </NcEmptyContent>

      <ul v-else class="results">
        <li v-for="podcast in results" :key="podcast.id" class="result">
          <img v-if="podcast.image" :src="podcast.image" alt="" class="cover" loading="lazy" />
          <div v-else class="cover cover--empty"><Podcast :size="28" /></div>
          <div class="details">
            <div class="title">{{ podcast.title }}</div>
            <div class="meta">{{ metaLine(podcast) }}</div>
          </div>
          <NcButton
            :variant="podcast.subscribed ? 'tertiary' : 'secondary'"
            :disabled="podcast.subscribed || subscribing.has(podcast.id)"
            @click="subscribeTo(podcast)">
            <template #icon>
              <NcLoadingIcon v-if="subscribing.has(podcast.id)" :size="20" />
              <Check v-else-if="podcast.subscribed" :size="20" />
              <Plus v-else :size="20" />
            </template>
            {{ podcast.subscribed ? t('jukebox', 'Subscribed') : t('jukebox', 'Subscribe') }}
          </NcButton>
        </li>
      </ul>
    </template>

    <div class="import">
      <p>{{
        t(
          'jukebox',
          'Moving from another podcast app? Export your podcasts there as an OPML file and import it here.',
        )
      }}</p>
      <input
        ref="fileInput"
        type="file"
        accept=".opml,.xml,text/x-opml,application/xml,text/xml"
        class="hidden-input"
        @change="importFile" />
      <NcButton :disabled="importing" @click="fileInput?.click()">
        <template #icon>
          <NcLoadingIcon v-if="importing" :size="20" />
          <FileUploadOutline v-else :size="20" />
        </template>
        {{ t('jukebox', 'Import from a file') }}
      </NcButton>
    </div>
  </NcDialog>
</template>

<script lang="ts">
  import { defineComponent, ref, computed, watch, onUnmounted, reactive } from 'vue'
  import { n, t } from '@nextcloud/l10n'
  import NcDialog from '@nextcloud/vue/components/NcDialog'
  import NcTextField from '@nextcloud/vue/components/NcTextField'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
  import FileUploadOutline from '@icons/FileUploadOutline.vue'
  import Magnify from '@icons/Magnify.vue'
  import MagnifyRemoveOutline from '@icons/MagnifyRemoveOutline.vue'
  import AlertCircleOutline from '@icons/AlertCircleOutline.vue'
  import Refresh from '@icons/Refresh.vue'
  import Podcast from '@icons/Podcast.vue'
  import Plus from '@icons/Plus.vue'
  import Check from '@icons/Check.vue'
  import { showError, showSuccess } from '@nextcloud/dialogs'
  import { axios } from '@/axios'
  import { feedErrorText } from '@/utils/feedErrors'
  import type { DirectoryPodcast, FeedErrorReason, PodcastSubscription } from '@/models/media'

  interface Genre {
    /** Apple's podcast genre ID, which the directory filters by */
    id: number
    label: string
  }

  export default defineComponent({
    name: 'AddPodcastModal',
    components: {
      NcDialog,
      NcTextField,
      NcButton,
      NcLoadingIcon,
      NcEmptyContent,
      FileUploadOutline,
      Magnify,
      MagnifyRemoveOutline,
      AlertCircleOutline,
      Refresh,
      Podcast,
      Plus,
      Check,
    },
    emits: {
      'add-subscription': (_subscription: PodcastSubscription) => true,
      imported: (_subscriptions: PodcastSubscription[]) => true,
      close: () => true,
    },
    setup(_, { emit }) {
      const query = ref('')
      const error = ref('')
      const submitting = ref(false)

      const isUrl = computed(() => {
        try {
          const url = new URL(query.value.trim())
          return url.protocol === 'http:' || url.protocol === 'https:'
        } catch {
          return false
        }
      })

      const genres: Genre[] = [
        { id: 1318, label: t('jukebox', 'Technology') },
        { id: 1489, label: t('jukebox', 'News') },
        { id: 1303, label: t('jukebox', 'Comedy') },
        { id: 1324, label: t('jukebox', 'Society & Culture') },
        { id: 1488, label: t('jukebox', 'True Crime') },
        { id: 1533, label: t('jukebox', 'Science') },
        { id: 1487, label: t('jukebox', 'History') },
        { id: 1321, label: t('jukebox', 'Business') },
        { id: 1304, label: t('jukebox', 'Education') },
        { id: 1512, label: t('jukebox', 'Health & Fitness') },
        { id: 1545, label: t('jukebox', 'Sports') },
        { id: 1310, label: t('jukebox', 'Music') },
        { id: 1309, label: t('jukebox', 'TV & Film') },
        { id: 1301, label: t('jukebox', 'Arts') },
        { id: 1483, label: t('jukebox', 'Fiction') },
        { id: 1305, label: t('jukebox', 'Kids & Family') },
        { id: 1502, label: t('jukebox', 'Leisure') },
        { id: 1314, label: t('jukebox', 'Religion & Spirituality') },
        { id: 1511, label: t('jukebox', 'Government') },
      ]
      const activeGenre = ref<Genre | null>(null)
      const toggleGenre = (genre: Genre) => {
        activeGenre.value = activeGenre.value?.id === genre.id ? null : genre
        load()
      }

      const term = computed(() => (isUrl.value ? '' : query.value.trim()))
      const resultsTitle = computed(() => {
        if (term.value) {
          return activeGenre.value
            ? t(
                'jukebox',
                'Results in {genre}',
                { genre: activeGenre.value.label },
                { escape: false },
              )
            : t('jukebox', 'Results')
        }
        return activeGenre.value
          ? t(
              'jukebox',
              'Popular in {genre}',
              { genre: activeGenre.value.label },
              { escape: false },
            )
          : t('jukebox', 'Popular podcasts')
      })

      // With nothing typed the list shows popular podcasts, so there's always something to pick
      const results = ref<DirectoryPodcast[]>([])
      const loading = ref(false)
      const failed = ref(false)
      // Typing fires overlapping requests; only the latest one may write results
      let latest = 0
      const load = async () => {
        const request = ++latest
        loading.value = true
        failed.value = false
        try {
          const genre = activeGenre.value?.id
          const res = term.value
            ? await axios.get('/podcasts/directory/search', {
                params: { term: term.value, genre },
              })
            : await axios.get('/podcasts/directory/top', { params: { genre } })
          if (request !== latest) return
          results.value = res.data.podcasts
        } catch (err) {
          if (request !== latest) return
          console.error('Podcast directory request failed:', err)
          results.value = []
          failed.value = true
        } finally {
          if (request === latest) loading.value = false
        }
      }
      load()

      let debounce: number | undefined
      watch(term, () => {
        window.clearTimeout(debounce)
        if (isUrl.value) return
        // Shows straight away, rather than the last list, while the new one waits
        loading.value = true
        debounce = window.setTimeout(load, 400)
      })
      onUnmounted(() => window.clearTimeout(debounce))

      const metaLine = (podcast: DirectoryPodcast) =>
        [
          podcast.author,
          podcast.genres.slice(0, 2).join(', '),
          podcast.episode_count
            ? n('jukebox', '%n episode', '%n episodes', podcast.episode_count)
            : null,
        ]
          .filter(Boolean)
          .join(' · ')

      const errorMessage = (err: unknown): string => {
        const response = (
          err as {
            response?: { status?: number; data?: { error?: string; reason?: FeedErrorReason } }
          }
        )?.response
        if (response?.status === 400) {
          if (response.data?.error === 'Invalid URL') {
            return t('jukebox', 'That isn’t a valid link.')
          }
          return feedErrorText(response.data?.reason)
        }
        return t('jukebox', 'Couldn’t add the podcast. Try again in a moment.')
      }

      const subscribing = reactive(new Set<number>())
      const subscribeTo = async (podcast: DirectoryPodcast) => {
        if (podcast.subscribed || subscribing.has(podcast.id)) return
        subscribing.add(podcast.id)
        try {
          const res = await axios.post('/podcasts/subscriptions', { url: podcast.feed_url })
          podcast.subscribed = true
          emit('add-subscription', res.data.subscription)
          showSuccess(
            t('jukebox', 'Subscribed to {title}', { title: podcast.title }, { escape: false }),
          )
        } catch (err) {
          showError(errorMessage(err))
        } finally {
          subscribing.delete(podcast.id)
        }
      }

      /** Resolves false on failure, which keeps the dialog open */
      const submit = async (): Promise<boolean> => {
        if (!isUrl.value || submitting.value) {
          return false
        }
        submitting.value = true
        try {
          const res = await axios.post('/podcasts/subscriptions', { url: query.value.trim() })
          emit('add-subscription', res.data.subscription)
          return true
        } catch (err) {
          error.value = errorMessage(err)
          return false
        } finally {
          submitting.value = false
        }
      }

      // The dialog ignores Enter and Escape typed into a field, so the field
      // handles both: Enter submits a feed address (closing on success), Escape closes.
      const submitFromField = async () => {
        if (!isUrl.value) {
          window.clearTimeout(debounce)
          load()
          return
        }
        if (await submit()) {
          emit('close')
        }
      }

      const buttons = computed(() =>
        isUrl.value
          ? [
              { label: t('jukebox', 'Cancel'), variant: 'secondary' as const },
              {
                label: t('jukebox', 'Add'),
                variant: 'primary' as const,
                disabled: submitting.value,
                callback: submit,
              },
            ]
          : [{ label: t('jukebox', 'Done'), variant: 'secondary' as const }],
      )

      const fileInput = ref<HTMLInputElement | null>(null)
      const importing = ref(false)
      const importFile = async () => {
        const file = fileInput.value?.files?.[0]
        if (!file) return
        importing.value = true
        try {
          const res = await axios.post('/podcasts/opml', { opml: await file.text() })
          const { added, existing, subscriptions } = res.data
          if (added > 0) {
            showSuccess(
              n(
                'jukebox',
                'Added %n podcast. Its episodes appear in a few minutes.',
                'Added %n podcasts. Their episodes appear in a few minutes.',
                added,
              ),
            )
          } else {
            showSuccess(
              n(
                'jukebox',
                'You’re already subscribed to the podcast in that file.',
                'You’re already subscribed to all %n podcasts in that file.',
                existing,
              ),
            )
          }
          emit('imported', subscriptions)
          emit('close')
        } catch (err) {
          const message = (err as { response?: { data?: { error?: string } } })?.response?.data
            ?.error
          showError(
            message === 'The file lists no podcasts'
              ? t('jukebox', 'That file doesn’t list any podcasts.')
              : message === 'Not an OPML file'
                ? t('jukebox', 'That isn’t an OPML file.')
                : t('jukebox', 'Couldn’t import the file. Try again in a moment.'),
          )
        } finally {
          importing.value = false
          if (fileInput.value) fileInput.value.value = ''
        }
      }

      return {
        query,
        error,
        isUrl,
        genres,
        activeGenre,
        toggleGenre,
        resultsTitle,
        results,
        loading,
        failed,
        load,
        metaLine,
        subscribing,
        subscribeTo,
        buttons,
        submitFromField,
        fileInput,
        importing,
        importFile,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .genres {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    margin-top: 1rem;
  }

  h4 {
    margin: 1rem 0 0.5rem;
  }

  .state {
    display: flex;
    justify-content: center;
    padding: 2rem 0;
  }

  .results {
    display: flex;
    flex-direction: column;
    max-height: 50vh;
    overflow-y: auto;
  }

  .result {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.5rem 0.25rem;
    border-radius: var(--border-radius-large);

    &:hover {
      background-color: var(--color-background-hover);
    }
  }

  .cover {
    flex: 0 0 auto;
    width: 56px;
    height: 56px;
    border-radius: var(--border-radius);
    object-fit: cover;

    &--empty {
      display: flex;
      align-items: center;
      justify-content: center;
      background-color: var(--color-background-dark);
      color: var(--color-text-maxcontrast);
    }
  }

  .details {
    flex: 1 1 auto;
    min-width: 0;
  }

  .title {
    font-weight: bold;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .meta {
    color: var(--color-text-maxcontrast);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .import {
    margin-top: 1.5rem;
    padding-top: 1rem;
    border-top: 1px solid var(--color-border);
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.5rem;

    p {
      color: var(--color-text-maxcontrast);
    }
  }

  .hidden-input {
    display: none;
  }
</style>
