<template>
  <NcDialog :name="episode.title || t('jukebox', 'Episode')" size="large" @closing="$emit('close')">
    <p class="meta">{{ meta }}</p>

    <NcLoadingIcon v-if="loading" :size="32" />
    <NcNoteCard v-else-if="failed" type="error">
      {{ t('jukebox', 'Couldn’t load the episode’s notes.') }}
    </NcNoteCard>
    <template v-else>
      <section v-if="chapters.length" class="chapters">
        <h3>{{ n('jukebox', '%n chapter', '%n chapters', chapters.length) }}</h3>
        <ol>
          <li v-for="(chapter, index) in chapters" :key="index">
            <button type="button" class="chapter" @click="playFrom(chapter.start)">
              <img
                v-if="chapter.image && !brokenImages.has(index)"
                :src="chapter.image"
                alt=""
                loading="lazy"
                class="chapter-image"
                @error="brokenImages.add(index)" />
              <span v-else-if="anyImages" class="chapter-image" aria-hidden="true" />
              <span class="chapter-time">{{ formatDuration(Math.floor(chapter.start)) }}</span>
              <span class="chapter-title">{{
                chapter.title || t('jukebox', 'Chapter {number}', { number: index + 1 })
              }}</span>
            </button>
            <a
              v-if="chapter.url"
              :href="chapter.url"
              target="_blank"
              rel="noopener noreferrer nofollow"
              class="chapter-link"
              :aria-label="t('jukebox', 'Open the chapter’s link')"
              :title="chapter.url">
              <OpenInNew :size="18" />
            </a>
          </li>
        </ol>
      </section>

      <!-- Sanitized in sanitizeShowNotes -->
      <!-- eslint-disable-next-line vue/no-v-html -->
      <div v-if="notes" class="show-notes" v-html="notes" />
      <p v-else-if="!chapters.length" class="muted">
        {{ t('jukebox', 'This episode has no show notes.') }}
      </p>
    </template>
  </NcDialog>
</template>

<script lang="ts">
  import { computed, defineComponent, ref, type PropType } from 'vue'
  import { n, t } from '@nextcloud/l10n'
  import NcDialog from '@nextcloud/vue/components/NcDialog'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
  import OpenInNew from '@icons/OpenInNew.vue'
  import { axios } from '@/axios'
  import type { PodcastEpisode } from '@/models/media'
  import playback, { podcastEpisodeToPlayable } from '@/composables/usePlayback'
  import { formatDate, formatDuration } from '@/utils/time'
  import { sanitizeShowNotes } from '@/utils/showNotes'

  interface Chapter {
    start: number
    title: string
    image: string | null
    url: string | null
  }

  export default defineComponent({
    name: 'EpisodeDetailsDialog',
    components: { NcDialog, NcLoadingIcon, NcNoteCard, OpenInNew },
    props: {
      episode: { type: Object as PropType<PodcastEpisode>, required: true },
    },
    emits: ['close'],
    setup(props, { emit }) {
      const loading = ref(true)
      const failed = ref(false)
      const notes = ref('')
      const chapters = ref<Chapter[]>([])
      // Chapter images that didn't load are left out rather than shown broken
      const brokenImages = ref(new Set<number>())

      axios
        .get(`/podcasts/episodes/${props.episode.id}/details`)
        .then((res) => {
          notes.value = res.data.notes ? sanitizeShowNotes(res.data.notes) : ''
          chapters.value = res.data.chapters
        })
        .catch((err) => {
          console.error('Failed to load episode details:', err)
          failed.value = true
        })
        .finally(() => {
          loading.value = false
        })

      const meta = computed(() =>
        [
          props.episode.pub_date ? formatDate(props.episode.pub_date) : null,
          props.episode.duration ? formatDuration(props.episode.duration) : null,
        ]
          .filter(Boolean)
          .join(' · '),
      )

      const playFrom = (seconds: number) => {
        playback.overwriteQueue(
          [{ ...podcastEpisodeToPlayable(props.episode), startAt: seconds }],
          0,
        )
        emit('close')
      }

      // Chapters without a picture keep the column when others have one
      const anyImages = computed(() => chapters.value.some((c) => c.image))

      return {
        loading,
        failed,
        notes,
        chapters,
        brokenImages,
        anyImages,
        meta,
        playFrom,
        formatDuration,
        n,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .meta,
  .muted {
    color: var(--color-text-maxcontrast);
  }

  .chapters {
    margin: 1rem 0;

    ol {
      list-style: none;
      padding: 0;
      margin: 0;
    }

    li {
      display: flex;
      align-items: center;
      gap: 0.25rem;
    }
  }

  .chapter {
    all: unset;
    flex: 1;
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.35rem 0.5rem;
    border-radius: var(--border-radius-element);
    cursor: pointer;

    &:hover {
      background: var(--color-background-hover);
    }

    &:focus-visible {
      outline: 2px solid var(--color-primary-element);
    }
  }

  .chapter-image {
    width: 40px;
    height: 40px;
    object-fit: cover;
    border-radius: var(--border-radius-small);
  }

  .chapter-time {
    min-width: 4.5rem;
    color: var(--color-text-maxcontrast);
    font-variant-numeric: tabular-nums;
  }

  .chapter-link {
    display: flex;
    padding: 0.5rem;
    color: var(--color-text-maxcontrast);
  }

  .show-notes {
    line-height: 1.6;
    overflow-wrap: anywhere;

    :deep(p) {
      margin: 0 0 0.75em;
    }

    :deep(a) {
      color: var(--color-main-text);
      text-decoration: underline;
    }

    :deep(ul),
    :deep(ol) {
      padding-inline-start: 1.5em;
      margin-bottom: 0.75em;
    }

    :deep(ul) {
      list-style: disc;
    }

    :deep(ol) {
      list-style: decimal;
    }
  }
</style>
