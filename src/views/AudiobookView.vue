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
          <NcButton
            v-if="filesUrl(details.book.folderPath, true)"
            variant="tertiary"
            :href="filesUrl(details.book.folderPath, true) ?? undefined">
            <template #icon><FolderOpenOutline :size="20" /></template>
            {{ t('jukebox', 'Open in Files') }}
          </NcButton>
        </div>
      </div>

      <section class="bookmarks">
        <h3>
          {{ t('jukebox', 'Bookmarks') }}
          <NcButton
            variant="tertiary"
            :disabled="!here || addingBookmark"
            :title="here ? '' : t('jukebox', 'Start listening to bookmark a spot')"
            @click="addBookmark">
            <template #icon><BookmarkPlus :size="20" /></template>
            {{ t('jukebox', 'Bookmark this spot') }}
          </NcButton>
        </h3>
        <p v-if="!bookmarks.length" class="muted">
          {{ t('jukebox', 'Mark places to come back to, with a note if you like.') }}
        </p>
        <ul v-else class="bookmark-list">
          <li v-for="bookmark in bookmarks" :key="bookmark.id" class="bookmark">
            <button type="button" class="bookmark-jump" @click="jumpTo(bookmark)">
              <Bookmark :size="20" />
              <span class="bookmark-place">
                <span class="chapter-title">{{ bookmarkChapter(bookmark) }}</span>
                <span class="muted">{{
                  formatDuration(Math.floor(bookmark.positionMs / 1000))
                }}</span>
              </span>
            </button>
            <NcTextField
              v-if="editing === bookmark.id"
              v-model="noteDraft"
              class="bookmark-note-field"
              :label="t('jukebox', 'Note')"
              autofocus
              @keydown.enter.prevent="saveNote(bookmark)"
              @keydown.esc="editing = null"
              @blur="saveNote(bookmark)" />
            <button v-else type="button" class="bookmark-note" @click="editNote(bookmark)">
              {{ bookmark.note || t('jukebox', 'Add note') }}
            </button>
            <NcButton
              variant="tertiary"
              :aria-label="t('jukebox', 'Remove bookmark')"
              @click="removeBookmark(bookmark)">
              <template #icon><Delete :size="20" /></template>
            </NcButton>
          </li>
        </ul>
      </section>

      <h3>{{ n('jukebox', '%n chapter', '%n chapters', details.chapters.length) }}</h3>
      <ol class="chapters">
        <li v-for="(chapter, i) in details.chapters" :key="i">
          <SelectableItem
            :selection="selection"
            :item-key="String(chapter.position)"
            class="chapter-row"
            data-context-menu
            :class="{
              'chapter-row--current': state.kind === 'started' && state.chapterIndex === i,
              'chapter-row--listened': isListened(chapter.position),
            }">
            <button
              type="button"
              class="chapter"
              :aria-current="
                state.kind === 'started' && state.chapterIndex === i ? 'step' : undefined
              "
              @click="playChapter(i)">
              <span class="chapter-title">
                <PlayingBars
                  v-if="chapterPlayState(chapter)"
                  class="chapter-playing"
                  :paused="chapterPlayState(chapter) === 'paused'"
                  :size="14" />
                <Check
                  v-else-if="isListened(chapter.position)"
                  :size="16"
                  class="listened-mark"
                  :aria-label="t('jukebox', 'Listened')"
                  :title="t('jukebox', 'Listened')" />
                {{ chapterTitle(i) }}
              </span>
              <span class="muted">{{ formatDuration(Math.round(chapter.durationMs / 1000)) }}</span>
            </button>
            <NcActions :aria-label="t('jukebox', 'Chapter actions')">
              <NcActionButton close-after-click @click="playChapter(i)">
                <template #icon><Play :size="20" /></template>
                {{ t('jukebox', 'Play from here') }}
              </NcActionButton>
              <NcActionButton close-after-click @click="queueChapter(i, true)">
                <template #icon><SkipNext :size="20" /></template>
                {{ t('jukebox', 'Play next') }}
              </NcActionButton>
              <NcActionButton close-after-click @click="queueChapter(i, false)">
                <template #icon><PlaylistPlus :size="20" /></template>
                {{ t('jukebox', 'Add to queue') }}
              </NcActionButton>
              <NcActionButton
                close-after-click
                @click="
                  addToPlaylist([{ type: 'chapter', id: `${details.book.id}:${chapter.position}` }])
                ">
                <template #icon><PlaylistStar :size="20" /></template>
                {{ t('jukebox', 'Add to playlist…') }}
              </NcActionButton>
              <NcActionSeparator />
              <NcActionButton
                v-if="!isListened(chapter.position)"
                :disabled="marking"
                close-after-click
                @click="markListened(chapter.position, true, false)">
                <template #icon><Check :size="20" /></template>
                {{ t('jukebox', 'Mark as listened') }}
              </NcActionButton>
              <NcActionButton
                :disabled="marking"
                close-after-click
                @click="markListened(chapter.position, true, true)">
                <template #icon><CheckAll :size="20" /></template>
                {{ t('jukebox', 'Mark as listened up to here') }}
              </NcActionButton>
              <NcActionButton
                v-if="isListened(chapter.position)"
                :disabled="marking"
                close-after-click
                @click="markListened(chapter.position, false, false)">
                <template #icon><Undo :size="20" /></template>
                {{ t('jukebox', 'Mark as not listened') }}
              </NcActionButton>
            </NcActions>
          </SelectableItem>
        </li>
      </ol>
    </div>
  </Page>
</template>

<script lang="ts">
  import { useLoader } from '@/composables/useLoader'
  import { computed, defineComponent, markRaw, ref, watch } from 'vue'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection, type SelectionAction } from '@/composables/useSelection'
  import { playlistAction, queueActions } from '@/utils/selectionActions'
  import { useRoute } from 'vue-router'
  import { n, t } from '@nextcloud/l10n'
  import { axios } from '@/axios'
  import type { AudiobookBookmark, AudiobookChapter, AudiobookDetails } from '@/models/media'
  import PlayingBars from '@/components/media/PlayingBars.vue'
  import { playStateOf } from '@/composables/useNowPlaying'
  import { showError } from '@nextcloud/dialogs'
  import NcTextField from '@nextcloud/vue/components/NcTextField'
  import Bookmark from '@icons/Bookmark.vue'
  import BookmarkPlus from '@icons/BookmarkPlus.vue'
  import FolderOpenOutline from '@icons/FolderOpenOutline.vue'
  import { filesUrl } from '@/utils/files'
  import Delete from '@icons/Delete.vue'
  import NcActions from '@nextcloud/vue/components/NcActions'
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'
  import NcActionSeparator from '@nextcloud/vue/components/NcActionSeparator'
  import Check from '@icons/Check.vue'
  import CheckAll from '@icons/CheckAll.vue'
  import Undo from '@icons/Undo.vue'
  import SkipNext from '@icons/SkipNext.vue'
  import PlaylistPlus from '@icons/PlaylistPlus.vue'
  import PlaylistStar from '@icons/PlaylistStar.vue'
  import { useAddToPlaylist } from '@/composables/useAddToPlaylist'
  import {
    audiobookCoverUrl,
    audiobookToPlayables,
    chapterToPlayable,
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
    components: {
      PlayingBars,
      SelectableItem,
      Page,
      NcButton,
      NcTextField,
      BookOpenVariant,
      Play,
      Bookmark,
      BookmarkPlus,
      Delete,
      FolderOpenOutline,
      NcActions,
      NcActionButton,
      NcActionSeparator,
      Check,
      CheckAll,
      Undo,
      SkipNext,
      PlaylistPlus,
      PlaylistStar,
    },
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

      const bookId = Number(route.params.id)
      const bookmarks = ref<AudiobookBookmark[]>([])
      useLoader(
        async () => {
          const res = await axios.get(`/audiobooks/${bookId}/bookmarks`)
          bookmarks.value = res.data.bookmarks
        },
        { label: 'bookmarks', quiet: () => true },
      )

      // Where you are in this book: the player if it's playing it, else your saved place
      const here = computed<{ fileIndex: number; positionMs: number } | null>(() => {
        const media = playback.currentMedia.value
        if (media?.type === 'audiobook' && media.bookId === bookId) {
          return {
            fileIndex: Number(media.fileIndex),
            positionMs: Math.floor(playback.currentTime.value * 1000),
          }
        }
        const progress = details.value?.progress
        return progress ? { fileIndex: progress.fileIndex, positionMs: progress.positionMs } : null
      })

      const sortBookmarks = () =>
        bookmarks.value.sort((a, b) => a.fileIndex - b.fileIndex || a.positionMs - b.positionMs)

      const addingBookmark = ref(false)
      const addBookmark = async () => {
        if (!here.value) return
        addingBookmark.value = true
        try {
          const res = await axios.post(`/audiobooks/${bookId}/bookmarks`, here.value)
          bookmarks.value.push(res.data.bookmark)
          sortBookmarks()
          editNote(res.data.bookmark)
        } catch (err) {
          console.error('Failed to add bookmark:', err)
          showError(t('jukebox', 'Couldn’t add the bookmark'))
        } finally {
          addingBookmark.value = false
        }
      }

      const editing = ref<number | null>(null)
      const noteDraft = ref('')
      const editNote = (bookmark: AudiobookBookmark) => {
        editing.value = bookmark.id
        noteDraft.value = bookmark.note ?? ''
      }
      const saveNote = async (bookmark: AudiobookBookmark) => {
        if (editing.value !== bookmark.id) return
        editing.value = null
        if ((bookmark.note ?? '') === noteDraft.value.trim()) return
        try {
          const res = await axios.put(`/audiobooks/${bookId}/bookmarks/${bookmark.id}`, {
            note: noteDraft.value,
          })
          bookmark.note = res.data.bookmark.note
        } catch (err) {
          console.error('Failed to save note:', err)
          showError(t('jukebox', 'Couldn’t save the note'))
        }
      }

      const removeBookmark = async (bookmark: AudiobookBookmark) => {
        try {
          await axios.delete(`/audiobooks/${bookId}/bookmarks/${bookmark.id}`)
          bookmarks.value = bookmarks.value.filter((b) => b.id !== bookmark.id)
        } catch (err) {
          console.error('Failed to remove bookmark:', err)
          showError(t('jukebox', 'Couldn’t remove the bookmark'))
        }
      }

      const bookmarkChapter = (bookmark: AudiobookBookmark) => {
        const chapters = details.value?.chapters ?? []
        let index = -1
        chapters.forEach((c, i) => {
          if (c.fileIndex === bookmark.fileIndex && c.startMs <= bookmark.positionMs) index = i
        })
        return index === -1 ? '' : chapterTitle(index)
      }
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

      const jumpTo = (bookmark: AudiobookBookmark) =>
        playFrom(bookmark.fileIndex, bookmark.positionMs / 1000)

      const { addToPlaylist } = useAddToPlaylist()
      const queueChapter = (index: number, next: boolean) => {
        const item = details.value ? chapterToPlayable(details.value, index) : null
        if (!item) return
        if (next) playback.addAsNext(item)
        else playback.addToQueue(item)
      }

      const listened = computed(() => new Set(details.value?.listened ?? []))
      const isListened = (position: number) => listened.value.has(position)
      // Played from this page, the queue or a playlist: by the stretch of the book playing
      const chapterPlayState = (chapter: AudiobookChapter) =>
        playStateOf({
          type: 'audiobook',
          id: null,
          bookId,
          fileIndex: chapter.fileIndex,
          startAt: chapter.startMs / 1000,
          endAt: (chapter.startMs + chapter.durationMs) / 1000,
        })
      const marking = ref(false)
      const markListened = async (position: number, value: boolean, upToHere: boolean) => {
        if (!details.value) return
        marking.value = true
        try {
          const res = await axios.post(`/audiobooks/${bookId}/chapters/${position}/listened`, {
            listened: value,
            upToHere,
          })
          details.value.listened = res.data.listened
          details.value.progress = res.data.progress
          details.value.book.progressMs = res.data.progress?.bookPositionMs ?? null
        } catch (err) {
          console.error('Failed to mark chapter:', err)
          showError(t('jukebox', 'Couldn’t mark the chapter'))
        } finally {
          marking.value = false
        }
      }

      // Several chapters at once; marked one at a time, in book order, as each
      // can move your place in the book
      const selection = useSelection(
        () => details.value?.chapters ?? [],
        (chapter) => String(chapter.position),
      )
      const markEach = async (chapters: AudiobookChapter[], value: boolean) => {
        for (const chapter of [...chapters].sort((a, b) => a.position - b.position)) {
          const res = await axios.post(
            `/audiobooks/${bookId}/chapters/${chapter.position}/listened`,
            { listened: value, upToHere: false },
          )
          if (details.value) {
            details.value.listened = res.data.listened
            details.value.progress = res.data.progress
            details.value.book.progressMs = res.data.progress?.bookPositionMs ?? null
          }
        }
      }
      registerSelection(
        selection,
        computed(() => {
          const index = (chapter: AudiobookChapter) =>
            details.value?.chapters.indexOf(chapter) ?? -1
          const actions: SelectionAction<AudiobookChapter>[] = [
            ...queueActions((chapter: AudiobookChapter) =>
              details.value ? chapterToPlayable(details.value, index(chapter)) : null,
            ),
            playlistAction((chapter: AudiobookChapter) => ({
              type: 'chapter' as const,
              id: `${bookId}:${chapter.position}`,
            })),
          ]
          const items = selection.items.value
          if (items.some((c) => !isListened(c.position))) {
            actions.push({
              id: 'listened',
              label: t('jukebox', 'Mark as listened'),
              icon: markRaw(Check),
              run: (chapters) =>
                markEach(
                  chapters.filter((c) => !isListened(c.position)),
                  true,
                ),
            })
          }
          if (items.some((c) => isListened(c.position))) {
            actions.push({
              id: 'not-listened',
              label: t('jukebox', 'Mark as not listened'),
              icon: markRaw(Undo),
              run: (chapters) =>
                markEach(
                  chapters.filter((c) => isListened(c.position)),
                  false,
                ),
            })
          }
          return actions
        }),
      )

      // Playing on into the next chapter finishes the one before, as the server
      // records it; the list shows it without loading the book again
      const hereChapter = computed(() => {
        const at = here.value
        const chapters = details.value?.chapters ?? []
        let index = -1
        chapters.forEach((c, i) => {
          if (at && c.fileIndex === at.fileIndex && c.startMs <= at.positionMs) index = i
        })
        return index
      })
      watch(hereChapter, (now, before) => {
        const finished = details.value?.chapters[before]
        if (
          details.value &&
          finished &&
          now === before + 1 &&
          playback.isPlaying.value &&
          !details.value.listened.includes(finished.position)
        ) {
          details.value.listened = [...details.value.listened, finished.position]
        }
      })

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
        selection,
        queueChapter,
        addToPlaylist,
        isListened,
        chapterPlayState,
        marking,
        markListened,
        resume,
        jumpTo,
        filesUrl,
        bookmarks,
        here,
        addingBookmark,
        addBookmark,
        editing,
        noteDraft,
        editNote,
        saveNote,
        removeBookmark,
        bookmarkChapter,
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

  .bookmarks h3 {
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }

  .bookmark-list {
    list-style: none;
    padding: 0;
    margin: 0 0 1.5rem;
  }

  .bookmark {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.25rem 0.5rem;
    border-radius: var(--border-radius-element);

    &:hover {
      background-color: var(--color-background-hover);
    }
  }

  .bookmark-jump,
  .bookmark-note {
    all: unset;
    cursor: pointer;
    border-radius: var(--border-radius-element);

    &:focus-visible {
      outline: 2px solid var(--color-primary-element);
    }
  }

  .bookmark-jump {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    min-width: 14rem;
  }

  .bookmark-place {
    display: flex;
    flex-direction: column;
  }

  .bookmark-note {
    flex: 1;
    color: var(--color-text-maxcontrast);
    font-style: italic;
  }

  .bookmark-note-field {
    flex: 1;
  }

  .chapters {
    list-style: none;
    padding: 0;
    margin: 0.5rem 0 0;
  }

  .chapter-row {
    display: flex;
    align-items: center;
    gap: 0.25rem;
    border-radius: var(--border-radius-element);

    &:hover,
    &:focus-within {
      background-color: var(--color-background-hover);
    }

    &--current,
    &--current:hover {
      background-color: var(--color-primary-element-light);
      font-weight: bold;
    }

    &--listened .chapter-title {
      color: var(--color-text-maxcontrast);
    }

    // Room for the selection checkbox at the row's start
    .chapter {
      padding-inline-start: 2.5rem;
    }
  }

  .chapter {
    all: unset;
    box-sizing: border-box;
    cursor: pointer;
    display: flex;
    justify-content: space-between;
    gap: 1rem;
    flex: 1;
    min-width: 0;
    padding: 0.6rem 0.75rem;
    border-radius: var(--border-radius-element);

    &:focus-visible {
      outline: 2px solid var(--color-primary-element);
    }
  }

  .chapter-title {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .listened-mark,
  .chapter-playing {
    display: inline-flex;
    vertical-align: middle;
    margin-inline-end: 0.25rem;
  }

  .chapter-playing {
    color: var(--color-primary-element);
  }
</style>
