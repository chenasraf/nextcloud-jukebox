<template>
  <Page placeholder="tile" :loader="loader" :error-message="errorMessage">
    <template #title>{{ t('jukebox', 'Audiobooks') }}</template>
    <template #title-actions>
      <SortMenu v-if="books.length" :sort="sort" />
      <ScanButton kind="audiobooks" :loader="loader" />
    </template>

    <div v-if="books.length" class="book-grid">
      <SelectableItem
        v-for="book in sorted"
        :key="book.id"
        :selection="selection"
        :item-key="String(book.id)"
        layout="card">
        <button type="button" class="book-card" @click="openBook(book)">
          <div class="cover-wrap">
            <img v-if="coverUrl(book)" :src="coverUrl(book)!" alt="" class="cover" loading="lazy" />
            <div v-else class="cover cover--empty">
              <BookOpenVariant :size="64" />
            </div>
            <div
              v-if="progress(book) !== null"
              class="progress"
              role="progressbar"
              :aria-valuenow="Math.round(progress(book)! * 100)"
              aria-valuemin="0"
              aria-valuemax="100"
              :aria-label="t('jukebox', 'Listened')">
              <div class="progress-fill" :style="{ width: `${progress(book)! * 100}%` }" />
            </div>
          </div>
          <div class="title">{{ book.title }}</div>
          <div v-if="book.author" class="byline">{{ book.author }}</div>
          <div v-if="book.series" class="byline">
            {{ book.seriesIndex ? `${book.series} #${book.seriesIndex}` : book.series }}
          </div>
        </button>
      </SelectableItem>
    </div>

    <EmptyLibrary v-else kind="audiobooks" />
  </Page>
</template>

<script lang="ts">
  import { useLoader } from '@/composables/useLoader'
  import { computed, defineComponent, ref } from 'vue'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection } from '@/composables/useSelection'
  import { pickActions } from '@/utils/selectionActions'
  import { useRouter } from 'vue-router'
  import { t } from '@nextcloud/l10n'
  import { axios } from '@/axios'
  import type { AudiobookSummary } from '@/models/media'
  import { audiobookCoverUrl, progressFraction } from '@/utils/audiobooks'

  import Page from '@/components/Page.vue'
  import ScanButton from '@/components/ScanButton.vue'
  import EmptyLibrary from '@/components/EmptyLibrary.vue'
  import BookOpenVariant from '@icons/BookOpenVariant.vue'
  import SortMenu from '@/components/SortMenu.vue'
  import { useSort } from '@/composables/useSort'
  import { byText, thenBy } from '@/utils/sorting'

  const byTitle = byText((book: AudiobookSummary) => book.title)
  // Series numbers can be "1.5" or "2a", so they compare as text, naturally
  const inSeries = thenBy(
    byText((book: AudiobookSummary) => book.series),
    byText((book) => book.seriesIndex),
    byTitle,
  )

  export default defineComponent({
    name: 'AudiobooksView',
    components: { ScanButton, SelectableItem, Page, EmptyLibrary, BookOpenVariant, SortMenu },
    setup() {
      const router = useRouter()
      const books = ref<AudiobookSummary[]>([])

      const loader = useLoader(
        async () => {
          const res = await axios.get('/audiobooks')
          books.value = res.data.books
        },
        { label: 'audiobooks' },
      )
      const errorMessage = t('jukebox', 'Couldn’t load your audiobooks')

      const sort = useSort<AudiobookSummary>('sort_audiobooks', [
        { value: 'title', label: t('jukebox', 'Title'), compare: byTitle },
        {
          value: 'author',
          label: t('jukebox', 'Author'),
          compare: thenBy(
            byText((book) => book.author),
            inSeries,
          ),
        },
        { value: 'series', label: t('jukebox', 'Series'), compare: inSeries },
      ])
      const sorted = computed(() => sort.apply(books.value))

      const openBook = (book: AudiobookSummary) => router.push(`/audiobooks/${book.id}`)

      const selection = useSelection(
        () => sorted.value,
        (book: AudiobookSummary) => String(book.id),
      )
      registerSelection(
        selection,
        computed(() =>
          pickActions((book: AudiobookSummary) => ({ type: 'audiobook', id: book.id })),
        ),
      )

      return {
        selection,
        books,
        sorted,
        sort,
        loader,
        errorMessage,
        openBook,
        coverUrl: audiobookCoverUrl,
        progress: progressFraction,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .book-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
    gap: 1.25rem;
    padding: 0.5rem 0;
  }

  .book-card {
    all: unset;
    cursor: pointer;
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    padding: 0.5rem;
    border-radius: var(--border-radius-element);

    &:hover,
    &:focus-visible {
      background-color: var(--color-background-hover);
    }

    &:focus-visible {
      outline: 2px solid var(--color-primary-element);
    }
  }

  .cover-wrap {
    position: relative;
  }

  .progress {
    position: absolute;
    inset: auto 8px 8px;
    height: 4px;
    border-radius: 2px;
    background-color: rgb(0 0 0 / 45%);
    overflow: hidden;
  }

  .progress-fill {
    height: 100%;
    background-color: var(--color-primary-element);
  }

  .cover {
    width: 100%;
    aspect-ratio: 1;
    object-fit: cover;
    border-radius: 8px;
  }

  .cover--empty {
    display: flex;
    align-items: center;
    justify-content: center;
    background-color: var(--color-background-dark);
    color: var(--color-text-maxcontrast);
  }

  .title {
    font-weight: bold;
    margin-top: 0.25rem;
    overflow: hidden;
    text-overflow: ellipsis;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
  }

  .byline {
    font-size: 0.9rem;
    color: var(--color-text-maxcontrast);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
</style>
