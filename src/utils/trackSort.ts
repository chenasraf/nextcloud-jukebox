import { t } from '@nextcloud/l10n'
import type { Track } from '@/models/media'
import { byNumber, byText, thenBy, type Compare, type SortOption } from '@/utils/sorting'

/** An album's songs in disc and track order */
export const inAlbum: Compare<Track> = thenBy(
  byNumber((track) => track.discNumber ?? 1),
  byNumber((track) => track.trackNumber),
  byText((track) => track.title),
)

const byAlbum = thenBy(
  byText((track: Track) => track.album),
  byText((track) => track.albumArtist),
  inAlbum,
)

const options: Record<string, () => SortOption<Track>> = {
  artist: () => ({
    value: 'artist',
    label: t('jukebox', 'Artist'),
    compare: thenBy(
      byText((track) => track.albumArtist || track.artist),
      byNumber((track) => track.year),
      byAlbum,
    ),
  }),
  album: () => ({ value: 'album', label: t('jukebox', 'Album'), compare: byAlbum }),
  title: () => ({
    value: 'title',
    label: t('jukebox', 'Title'),
    compare: thenBy(
      byText((track) => track.title),
      byText((track) => track.artist),
    ),
  }),
  'year-newest': () => ({
    value: 'year-newest',
    label: t('jukebox', 'Year, newest first'),
    compare: thenBy(
      byNumber((track) => track.year, true),
      byAlbum,
    ),
  }),
  'year-oldest': () => ({
    value: 'year-oldest',
    label: t('jukebox', 'Year, oldest first'),
    compare: thenBy(
      byNumber((track) => track.year),
      byAlbum,
    ),
  }),
  added: () => ({
    value: 'added',
    label: t('jukebox', 'Recently added'),
    compare: thenBy(
      byNumber((track) => track.mtime, true),
      byAlbum,
    ),
  }),
}

/** The ways to order a list of songs, in the order the server's setting lists them */
export const trackSortOptions = (values: string[]): SortOption<Track>[] =>
  values.map((value) => options[value]!())
