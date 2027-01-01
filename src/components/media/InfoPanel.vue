<template>
  <div class="info-panel">
    <NcEmptyContent v-if="!media" :name="t('jukebox', 'Nothing playing')">
      <template #icon><MusicNoteOff /></template>
    </NcEmptyContent>

    <template v-else>
      <header class="info-header">
        <img v-if="cover" :src="cover" alt="" class="info-cover" />
        <div class="info-titles">
          <h3>{{ heading }}</h3>
          <p v-if="subheading" class="muted">{{ subheading }}</p>
        </div>
      </header>

      <dl v-if="rows.length" class="facts">
        <template v-for="row in rows" :key="row.label">
          <dt>{{ row.label }}</dt>
          <dd>
            <router-link v-if="row.to" :to="row.to">{{ row.value }}</router-link>
            <a
              v-else-if="row.href"
              :href="row.href"
              target="_blank"
              rel="noopener noreferrer nofollow">
              {{ row.value }}
            </a>
            <template v-else>{{ row.value }}</template>
          </dd>
        </template>
      </dl>

      <div v-if="filesLink || pageLink || unsavedStation" class="info-actions">
        <SaveStationButton
          v-if="unsavedStation"
          :station="unsavedStation"
          variant="secondary"
          with-label />
        <NcButton v-if="pageLink" variant="secondary" :to="pageLink.to">
          {{ pageLink.label }}
        </NcButton>
        <NcButton v-if="filesLink" variant="tertiary" :href="filesLink">
          <template #icon><FolderOpenOutline :size="20" /></template>
          {{ t('jukebox', 'Open in Files') }}
        </NcButton>
      </div>

      <!-- Track: the album and artist it belongs to -->
      <section v-if="album" class="info-block">
        <router-link :to="album.to" class="block-link">
          <img v-if="album.cover" :src="album.cover" alt="" class="block-cover" />
          <span>
            <strong>{{ album.name }}</strong>
            <span class="muted">{{ album.summary }}</span>
          </span>
        </router-link>
      </section>
      <section v-if="artist" class="info-block">
        <router-link :to="artist.to" class="block-link">
          <AccountMusic :size="40" class="block-icon" />
          <span>
            <strong>{{ artist.name }}</strong>
            <span class="muted">{{ artist.summary }}</span>
          </span>
        </router-link>
      </section>

      <!-- Audiobook: where you are, and its chapters -->
      <section v-if="book && book.chapters.length" class="info-block">
        <h4>{{ n('jukebox', '%n chapter', '%n chapters', book.chapters.length) }}</h4>
        <ol class="chapter-list">
          <li v-for="(chapter, index) in book.chapters" :key="index">
            <button
              type="button"
              :class="{ current: index === currentChapter }"
              @click="playChapter(index)">
              <span class="chapter-name">
                {{ chapter.title || t('jukebox', 'Chapter {number}', { number: index + 1 }) }}
              </span>
              <span class="muted">{{ formatDuration(Math.round(chapter.durationMs / 1000)) }}</span>
            </button>
          </li>
        </ol>
      </section>

      <!-- Podcast episode: its show notes, sanitized in sanitizeShowNotes -->
      <section v-if="notes" class="info-block">
        <h4>{{ t('jukebox', 'Show notes') }}</h4>
        <!-- eslint-disable-next-line vue/no-v-html -->
        <div class="show-notes" v-html="notes" />
      </section>
    </template>
  </div>
</template>

<script lang="ts">
  import { computed, defineComponent, ref, watch } from 'vue'
  import { filesUrl } from '@/utils/files'
  import { n, t } from '@nextcloud/l10n'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
  import AccountMusic from '@icons/AccountMusic.vue'
  import FolderOpenOutline from '@icons/FolderOpenOutline.vue'
  import MusicNoteOff from '@icons/MusicNoteOff.vue'
  import { axios } from '@/axios'
  import playback from '@/composables/usePlayback'
  import { useRadioNowPlaying } from '@/composables/useRadioNowPlaying'
  import { useRadioStations } from '@/composables/useRadioStations'
  import SaveStationButton from '@/components/media/SaveStationButton.vue'
  import type { Album, Artist, AudiobookDetails, RadioStation } from '@/models/media'
  import { audiobookCoverUrl, audiobookToPlayables } from '@/utils/audiobooks'
  import { getAlbumPath, getArtistPath, getGenrePath } from '@/utils/routing'
  import { sanitizeShowNotes } from '@/utils/showNotes'
  import { formatDate, formatDuration } from '@/utils/time'

  interface Row {
    label: string
    value: string
    to?: string
    href?: string
  }

  // One request per item and endpoint while the page is open, however often the tab is shown
  const responses = new Map<string, Promise<unknown>>()
  function cachedGet<T>(url: string): Promise<T> {
    if (!responses.has(url)) {
      const request = axios.get(url).then((res) => res.data as T)
      // A failed request is tried again next time
      request.catch(() => responses.delete(url))
      responses.set(url, request)
    }
    return responses.get(url) as Promise<T>
  }

  const text = (value: unknown): string | null =>
    typeof value === 'string' && value.trim() !== '' ? value.trim() : null
  const number = (value: unknown): number | null =>
    typeof value === 'number' && Number.isFinite(value) && value > 0 ? value : null

  /** A web address as people read it: no scheme or trailing slash, and readable letters */
  function displayUrl(url: string): string {
    let shown = url.replace(/^https?:\/\/(www\.)?/, '').replace(/\/$/, '')
    try {
      shown = decodeURI(shown)
    } catch {
      // Not valid percent-encoding: show it as it is
    }
    return shown
  }

  /** The rows that have a value, in order; the others come in as false, '', 0 or null */
  function rowsOf(candidates: unknown[]): Row[] {
    return candidates.filter(
      (r): r is Row => typeof r === 'object' && r !== null && (r as Row).value !== '',
    )
  }

  export default defineComponent({
    name: 'InfoPanel',
    components: {
      NcButton,
      NcEmptyContent,
      AccountMusic,
      FolderOpenOutline,
      MusicNoteOff,
      SaveStationButton,
    },
    setup() {
      const media = playback.currentMedia
      const radioStations = useRadioStations()

      // A station the listener is trying out, offered to keep
      watch(
        () => media.value?.type === 'radio',
        (isRadio) => isRadio && void radioStations.ensureLoaded().catch(() => {}),
        { immediate: true },
      )
      const unsavedStation = computed(() => {
        const item = media.value
        if (item?.type !== 'radio' || !radioStations.loaded.value) return null
        return radioStations.isSaved(item.remoteUuid) ? null : (item as unknown as RadioStation)
      })
      const radio = useRadioNowPlaying()

      // Filled from the detail endpoints for the item showing
      const albumDetails = ref<Album | null>(null)
      const artistDetails = ref<Artist | null>(null)
      // The episode names its podcast; asking for the podcast would also clear its notifications
      const podcast = computed(() => {
        const item = media.value
        const id = item?.type === 'podcast' ? number(item.subscription_id) : null
        return id ? { id, title: text(item?.podcast_title), image: null as string | null } : null
      })
      const notes = ref('')
      const book = ref<AudiobookDetails | null>(null)

      watch(
        media,
        (item, previous) => {
          if (item && previous && item.type === previous.type && item.id === previous.id) return
          albumDetails.value = null
          artistDetails.value = null
          notes.value = ''
          if (!item) return
          // Only the item still playing gets its details shown
          const still = () => media.value === item
          if (item.type === 'track') {
            const albumArtist = text(item.albumArtist) ?? text(item.artist)
            const albumName = text(item.album)
            if (albumArtist && albumName) {
              cachedGet<Album>(`/music${getAlbumPath(albumArtist, albumName)}`)
                .then((data) => still() && (albumDetails.value = data))
                .catch(() => {})
            }
            if (albumArtist) {
              cachedGet<Artist>(`/music${getArtistPath(albumArtist)}`)
                .then((data) => still() && (artistDetails.value = data))
                .catch(() => {})
            }
          } else if (item.type === 'podcast') {
            cachedGet<{ notes: string | null }>(`/podcasts/episodes/${item.id}/details`)
              .then(
                (data) =>
                  still() && (notes.value = data.notes ? sanitizeShowNotes(data.notes) : ''),
              )
              .catch(() => {})
          } else if (item.type === 'audiobook') {
            if (book.value?.book.id !== item.bookId) book.value = null
            cachedGet<AudiobookDetails>(`/audiobooks/${item.bookId}`)
              .then((data) => still() && (book.value = data))
              .catch(() => {})
          }
          if (item.type !== 'audiobook') book.value = null
        },
        { immediate: true },
      )

      const cover = computed(() => {
        const item = media.value
        if (!item) return null
        if (item.type === 'track') return text(item.albumArt) ?? albumDetails.value?.cover ?? null
        if (item.type === 'podcast') return text(item.image) ?? podcast.value?.image ?? null
        if (item.type === 'audiobook') return book.value ? audiobookCoverUrl(book.value.book) : null
        if (item.type === 'radio') return text(item.favicon)
        if (item.type === 'video' || item.type === 'youtube') return text(item.thumbnail)
        return null
      })

      const heading = computed(() => {
        const item = media.value
        if (!item) return ''
        if (item.type === 'audiobook') return book.value?.book.title ?? text(item.album) ?? ''
        return text(item.title) ?? text(item.name) ?? t('jukebox', 'Untitled')
      })

      const subheading = computed(() => {
        const item = media.value
        if (!item) return null
        if (item.type === 'track') return text(item.artist)
        if (item.type === 'podcast') return podcast.value?.title ?? null
        if (item.type === 'audiobook') return book.value?.book.author ?? text(item.artist)
        if (item.type === 'radio') return radio.title.value
        return null
      })

      const currentChapter = computed(() => {
        const item = media.value
        if (item?.type !== 'audiobook' || !book.value) return -1
        const now = playback.currentTime.value * 1000
        let index = -1
        book.value.chapters.forEach((chapter, i) => {
          if (chapter.fileIndex === item.fileIndex && chapter.startMs <= now) index = i
        })
        return index
      })

      // Someone else's song or video, from a shared playlist: its file, album
      // and artist are in their library, not yours, so nothing links there
      const rows = computed<Row[]>(() =>
        media.value?.shared ? ownRows.value.map(({ to: _to, ...row }) => row) : ownRows.value,
      )
      const ownRows = computed<Row[]>(() => {
        const item = media.value
        if (!item) return []
        if (item.type === 'track') {
          const artist = text(item.artist)
          const albumArtist = text(item.albumArtist)
          const albumName = text(item.album)
          const genre = text(item.genre)
          const trackNumber = number(item.trackNumber)
          const disc = number(item.discNumber)
          return rowsOf([
            artist && {
              label: t('jukebox', 'Artist'),
              value: artist,
              to: getArtistPath(albumArtist ?? artist),
            },
            albumArtist &&
              albumArtist !== artist && {
                label: t('jukebox', 'Album artist'),
                value: albumArtist,
                to: getArtistPath(albumArtist),
              },
            albumName && {
              label: t('jukebox', 'Album'),
              value: albumName,
              to: getAlbumPath(albumArtist ?? artist ?? '', albumName),
            },
            number(item.year) && { label: t('jukebox', 'Year'), value: String(item.year) },
            genre && { label: t('jukebox', 'Genre'), value: genre, to: getGenrePath(genre) },
            trackNumber && {
              label: t('jukebox', 'Track'),
              value: disc
                ? t('jukebox', '{track} on disc {disc}', { track: trackNumber, disc })
                : String(trackNumber),
            },
            number(item.duration) && {
              label: t('jukebox', 'Length'),
              value: formatDuration(Number(item.duration)),
            },
            text(item.codec) && {
              label: t('jukebox', 'Format'),
              value: String(item.codec).toUpperCase(),
            },
            number(item.bitrate) && {
              label: t('jukebox', 'Bitrate'),
              value: t('jukebox', '{rate} kbps', { rate: Math.round(Number(item.bitrate)) }),
            },
          ])
        }
        if (item.type === 'podcast') {
          const position = number(item.position)
          const duration = number(item.duration)
          return rowsOf([
            podcast.value?.title && {
              label: t('jukebox', 'Podcast'),
              value: podcast.value.title,
              to: `/podcasts/${podcast.value.id}`,
            },
            text(item.pub_date) && {
              label: t('jukebox', 'Published'),
              value: formatDate(String(item.pub_date)),
            },
            duration && { label: t('jukebox', 'Length'), value: formatDuration(duration) },
            item.played === true
              ? { label: t('jukebox', 'Progress'), value: t('jukebox', 'Played') }
              : position &&
                duration && {
                  label: t('jukebox', 'Progress'),
                  value: t('jukebox', '{position} of {duration}', {
                    position: formatDuration(position),
                    duration: formatDuration(duration),
                  }),
                },
          ])
        }
        if (item.type === 'audiobook') {
          const details = book.value
          if (!details) return []
          const progress = details.progress
          const chapter = details.chapters[currentChapter.value]
          return rowsOf([
            details.book.author && { label: t('jukebox', 'Author'), value: details.book.author },
            details.book.narrator && {
              label: t('jukebox', 'Narrator'),
              value: details.book.narrator,
            },
            details.book.series && {
              label: t('jukebox', 'Series'),
              value: details.book.seriesIndex
                ? `${details.book.series} #${details.book.seriesIndex}`
                : details.book.series,
            },
            chapter && {
              label: t('jukebox', 'Chapter'),
              value:
                chapter.title ||
                t('jukebox', 'Chapter {number}', { number: currentChapter.value + 1 }),
            },
            number(details.book.duration) && {
              label: t('jukebox', 'Length'),
              value: formatDuration(details.book.duration),
            },
            progress &&
              details.book.duration > 0 && {
                label: t('jukebox', 'Progress'),
                value: t('jukebox', '{percent}% listened', {
                  percent: Math.min(
                    100,
                    Math.round((progress.bookPositionMs / 1000 / details.book.duration) * 100),
                  ),
                }),
              },
          ])
        }
        if (item.type === 'radio') {
          const homepage = text(item.homepage)
          const tags = text(item.tags)
          return rowsOf([
            radio.title.value && { label: t('jukebox', 'Playing'), value: radio.title.value },
            text(item.country) && { label: t('jukebox', 'Country'), value: String(item.country) },
            text(item.language) && {
              label: t('jukebox', 'Language'),
              value: String(item.language),
            },
            tags && {
              label: t('jukebox', 'Tags'),
              value: tags
                .split(',')
                .map((tag) => tag.trim())
                .filter(Boolean)
                .join(', '),
            },
            (text(item.codec) || number(item.bitrate)) && {
              label: t('jukebox', 'Format'),
              value: [
                text(item.codec),
                number(item.bitrate) && t('jukebox', '{rate} kbps', { rate: Number(item.bitrate) }),
              ]
                .filter(Boolean)
                .join(' · '),
            },
            homepage &&
              /^https?:\/\//.test(homepage) && {
                label: t('jukebox', 'Website'),
                value: displayUrl(homepage),
                href: homepage,
              },
          ])
        }
        if (item.type === 'youtube') {
          const channel = text(item.channelName)
          const channelUrl = text(item.channelUrl)
          const url = text(item.url)
          return rowsOf([
            channel && {
              label: t('jukebox', 'Channel'),
              value: channel,
              href: channelUrl && /^https?:\/\//.test(channelUrl) ? channelUrl : undefined,
            },
            number(item.duration) && {
              label: t('jukebox', 'Length'),
              value: formatDuration(Number(item.duration)),
            },
            url && { label: t('jukebox', 'YouTube'), value: displayUrl(url), href: url },
          ])
        }
        if (item.type === 'video') {
          const genre = text(item.genre)
          const width = number(item.width)
          const height = number(item.height)
          return rowsOf([
            number(item.year) && { label: t('jukebox', 'Year'), value: String(item.year) },
            genre && { label: t('jukebox', 'Genre'), value: genre },
            number(item.duration) && {
              label: t('jukebox', 'Length'),
              value: formatDuration(Number(item.duration)),
            },
            width && height && { label: t('jukebox', 'Resolution'), value: `${width} × ${height}` },
            text(item.videoCodec) && {
              label: t('jukebox', 'Video'),
              value: String(item.videoCodec),
            },
            text(item.audioCodec) && {
              label: t('jukebox', 'Audio'),
              value: String(item.audioCodec),
            },
            number(item.framerate) && {
              label: t('jukebox', 'Frame rate'),
              value: t('jukebox', '{rate} fps', {
                rate: Math.round(Number(item.framerate) * 100) / 100,
              }),
            },
          ])
        }
        return []
      })

      const filesLink = computed(() => {
        const item = media.value
        if (item?.shared) return null
        return item?.type === 'track' || item?.type === 'video' ? filesUrl(item.path) : null
      })

      const pageLink = computed(() => {
        const item = media.value
        if (item?.shared) return null
        if (item?.type === 'video')
          return { to: `/videos/${item.id}`, label: t('jukebox', 'Open video page') }
        if (item?.type === 'youtube')
          return { to: `/youtube/${item.id}`, label: t('jukebox', 'Open video page') }
        if (item?.type === 'audiobook')
          return { to: `/audiobooks/${item.bookId}`, label: t('jukebox', 'Open book') }
        if (item?.type === 'podcast' && podcast.value)
          return { to: `/podcasts/${podcast.value.id}`, label: t('jukebox', 'Open podcast') }
        return null
      })

      const album = computed(() => {
        const item = media.value
        const details = albumDetails.value
        if (item?.type !== 'track' || item.shared || !details) return null
        const length = details.tracks.reduce((sum, track) => sum + (track.duration ?? 0), 0)
        return {
          name: details.album,
          cover: details.cover,
          to: getAlbumPath(details.albumArtist, details.album),
          summary: [
            details.year,
            n('jukebox', '%n track', '%n tracks', details.tracks.length),
            length > 0 ? formatDuration(length) : null,
          ]
            .filter(Boolean)
            .join(' · '),
        }
      })

      const artist = computed(() => {
        const details = artistDetails.value
        if (media.value?.type !== 'track' || media.value.shared || !details) return null
        return {
          name: details.name,
          to: getArtistPath(details.name),
          summary: n('jukebox', '%n album', '%n albums', details.albums.length),
        }
      })

      const playChapter = (index: number) => {
        const details = book.value
        const chapter = details?.chapters[index]
        if (details && chapter) {
          playback.overwriteQueue(
            audiobookToPlayables(details, chapter.fileIndex, chapter.startMs / 1000),
            chapter.fileIndex,
          )
        }
      }

      return {
        media,
        cover,
        heading,
        subheading,
        rows,
        filesLink,
        pageLink,
        unsavedStation,
        album,
        artist,
        book,
        notes,
        currentChapter,
        playChapter,
        formatDuration,
        n,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .info-panel {
    padding: 0.5rem 0;
  }

  .muted {
    color: var(--color-text-maxcontrast);
  }

  .info-header {
    display: flex;
    gap: 0.75rem;
    align-items: center;
    margin-bottom: 1rem;

    h3 {
      margin: 0;
      font-size: 1.1em;
      overflow-wrap: anywhere;
    }

    p {
      margin: 0;
    }
  }

  .info-cover {
    width: 72px;
    height: 72px;
    object-fit: cover;
    border-radius: var(--border-radius-large);
    flex-shrink: 0;
  }

  .facts {
    display: grid;
    grid-template-columns: max-content 1fr;
    gap: 0.35rem 1rem;
    margin: 0 0 1rem;

    dt,
    dd {
      margin: 0;
      padding: 0;
      line-height: 1.4;
      height: auto;
      text-align: start;
    }

    dt {
      color: var(--color-text-maxcontrast);
    }

    dd {
      overflow-wrap: anywhere;
    }

    a {
      text-decoration: underline;
    }
  }

  .info-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    margin-bottom: 1rem;
  }

  .info-block {
    margin-bottom: 1rem;

    h4 {
      margin: 0 0 0.5rem;
    }
  }

  .block-link {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.5rem;
    border-radius: var(--border-radius-large);

    &:hover,
    &:focus-visible {
      background: var(--color-background-hover);
    }

    > span {
      display: flex;
      flex-direction: column;
    }
  }

  .block-cover {
    width: 40px;
    height: 40px;
    object-fit: cover;
    border-radius: var(--border-radius-small);
  }

  .chapter-list {
    list-style: none;
    padding: 0;
    margin: 0;

    button {
      all: unset;
      box-sizing: border-box;
      display: flex;
      justify-content: space-between;
      gap: 0.5rem;
      width: 100%;
      padding: 0.3rem 0.5rem;
      border-radius: var(--border-radius-element);
      cursor: pointer;

      &:hover {
        background: var(--color-background-hover);
      }

      &:focus-visible {
        outline: 2px solid var(--color-primary-element);
      }

      &.current {
        font-weight: bold;
        background: var(--color-primary-element-light);
      }
    }
  }

  .show-notes {
    line-height: 1.6;
    overflow-wrap: anywhere;

    :deep(p) {
      margin: 0 0 0.75em;
    }

    :deep(a) {
      text-decoration: underline;
    }

    :deep(ul) {
      list-style: disc;
      padding-inline-start: 1.5em;
    }

    :deep(ol) {
      list-style: decimal;
      padding-inline-start: 1.5em;
    }
  }
</style>
