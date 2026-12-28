<template>
  <Page
    placeholder="detail"
    :loader="loader"
    :error-message="errorMessage"
    back-to="/audiobooks"
    :back-label="backLabel">
    <template #title>{{ details?.book.title || t('jukebox', 'Audiobook') }}</template>

    <div v-if="details" class="book">
      <div class="book-header">
        <img v-if="cover" :src="cover" alt="" class="cover" />
        <div v-else class="cover cover--empty"><BookOpenVariant :size="64" /></div>
        <div class="meta">
          <h2>{{ details.book.title }}</h2>
          <p v-if="details.book.author">{{ details.book.author }}</p>
          <p v-if="details.book.narrator" class="muted">
            {{
              t(
                'jukebox',
                'Narrated by {narrator}',
                { narrator: details.book.narrator },
                { escape: false },
              )
            }}
          </p>
          <p v-if="details.book.series" class="muted">
            {{
              details.book.seriesIndex
                ? t(
                    'jukebox',
                    '{series}, book {index}',
                    {
                      series: details.book.series,
                      index: details.book.seriesIndex,
                    },
                    { escape: false },
                  )
                : details.book.series
            }}
          </p>
          <p class="muted">{{ formatDuration(details.book.duration) }}</p>
          <template v-if="state.kind === 'started'">
            <NcButton variant="primary" @click="resume">
              <template #icon><Play :size="20" /></template>
              {{ t('jukebox', 'Resume') }}
            </NcButton>
            <p class="muted">
              {{
                t(
                  'jukebox',
                  '{chapter}, at {time}',
                  {
                    chapter: chapterTitle(state.chapterIndex),
                    time: formatDuration(Math.floor(state.chapterOffsetMs / 1000)),
                  },
                  { escape: false },
                )
              }}
            </p>
          </template>
          <NcButton v-else variant="primary" @click="playChapter(0)">
            <template #icon><Play :size="20" /></template>
            {{ state.kind === 'finished' ? t('jukebox', 'Listen again') : t('jukebox', 'Play') }}
          </NcButton>
        </div>
      </div>

      <h3>{{ n('jukebox', '%n chapter', '%n chapters', details.chapters.length) }}</h3>
      <ol class="chapters">
        <li v-for="(chapter, i) in details.chapters" :key="i">
          <button
            type="button"
            class="chapter"
            :class="{ 'chapter--current': state.kind === 'started' && state.chapterIndex === i }"
            :aria-current="
              state.kind === 'started' && state.chapterIndex === i ? 'step' : undefined
            "
            @click="playChapter(i)">
            <span class="chapter-title">{{ chapterTitle(i) }}</span>
            <span class="muted">{{ formatDuration(Math.round(chapter.durationMs / 1000)) }}</span>
          </button>
        </li>
      </ol>
    </div>
  </Page>
</template>

<script lang="ts">
  import { useLoader } from '@/composables/useLoader'
  import { computed, defineComponent, ref } from 'vue'
  import { useRoute } from 'vue-router'
  import { n, t } from '@nextcloud/l10n'
  import { axios } from '@/axios'
  import type { AudiobookDetails } from '@/models/media'
  import {
    audiobookCoverUrl,
    audiobookToPlayables,
    listeningState,
    type ListeningState,
  } from '@/utils/audiobooks'
  import { formatDuration } from '@/utils/time'
  import playback from '@/composables/usePlayback'

  import Page from '@/components/Page.vue'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import BookOpenVariant from '@icons/BookOpenVariant.vue'
  import Play from '@icons/Play.vue'

  export default defineComponent({
    name: 'AudiobookView',
    components: { Page, NcButton, BookOpenVariant, Play },
    setup() {
      const route = useRoute()
      const details = ref<AudiobookDetails | null>(null)

      const loader = useLoader(
        async () => {
          const res = await axios.get(`/audiobooks/${route.params.id as string}`)
          details.value = res.data
        },
        { label: 'audiobook' },
      )
      const errorMessage = t('jukebox', 'Couldn’t load this audiobook')
      const backLabel = t('jukebox', 'Back to audiobooks')

      const cover = computed(() => (details.value ? audiobookCoverUrl(details.value.book) : null))
      const state = computed<ListeningState>(() =>
        details.value ? listeningState(details.value) : { kind: 'new' },
      )

      const chapterTitle = (index: number) =>
        details.value?.chapters[index]?.title ||
        t('jukebox', 'Chapter {n}', { n: index + 1 }, { escape: false })

      const playFrom = (fileIndex: number, seconds: number) => {
        if (!details.value) {
          return
        }
        playback.overwriteQueue(audiobookToPlayables(details.value, fileIndex, seconds), fileIndex)
      }

      const playChapter = (index: number) => {
        const chapter = details.value?.chapters[index]
        if (chapter) {
          playFrom(chapter.fileIndex, chapter.startMs / 1000)
        }
      }

      const resume = () => {
        const progress = details.value?.progress
        if (progress) {
          playFrom(progress.fileIndex, progress.positionMs / 1000)
        }
      }

      return {
        details,
        loader,
        errorMessage,
        backLabel,
        cover,
        state,
        chapterTitle,
        playChapter,
        resume,
        formatDuration,
        n,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .book-header {
    display: flex;
    gap: 1.5rem;
    align-items: flex-start;
    margin-bottom: 1.5rem;

    .meta {
      display: flex;
      flex-direction: column;
      gap: 0.25rem;
      align-items: flex-start;

      h2 {
        margin: 0;
      }

      p {
        margin: 0;
      }

      .button-vue {
        margin-top: 0.75rem;
      }
    }
  }

  .cover {
    width: 180px;
    height: 180px;
    object-fit: cover;
    border-radius: 8px;
    flex-shrink: 0;
  }

  .cover--empty {
    display: flex;
    align-items: center;
    justify-content: center;
    background-color: var(--color-background-dark);
    color: var(--color-text-maxcontrast);
  }

  .muted {
    color: var(--color-text-maxcontrast);
  }

  .chapters {
    list-style: none;
    padding: 0;
    margin: 0.5rem 0 0;
  }

  .chapter {
    all: unset;
    box-sizing: border-box;
    cursor: pointer;
    display: flex;
    justify-content: space-between;
    gap: 1rem;
    width: 100%;
    padding: 0.6rem 0.75rem;
    border-radius: var(--border-radius-element);

    &:hover,
    &:focus-visible {
      background-color: var(--color-background-hover);
    }

    &:focus-visible {
      outline: 2px solid var(--color-primary-element);
    }

    &--current {
      background-color: var(--color-primary-element-light);
      font-weight: bold;
    }
  }

  .chapter-title {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
</style>
