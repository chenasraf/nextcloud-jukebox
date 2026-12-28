import { axios } from '@/axios'
import type { AudiobookDetails, AudiobookSummary } from '@/models/media'
import type { Playable } from '@/composables/usePlayback'

export function audiobookCoverUrl(book: AudiobookSummary): string | null {
  return book.hasCover ? `${axios.defaults.baseURL}/audiobooks/${book.id}/cover` : null
}

/**
 * One queue item per file of the book. The item for `startFileIndex` starts at
 * `startSeconds`, so a chapter inside a long file plays from its beginning.
 */
export function audiobookToPlayables(
  details: AudiobookDetails,
  startFileIndex = 0,
  startSeconds = 0,
): Playable[] {
  const { book, files, chapters } = details
  return files.map((file) => {
    const fileChapters = chapters.filter((c) => c.fileIndex === file.index)
    const durationMs = fileChapters.reduce((sum, c) => sum + c.durationMs, 0)
    return {
      type: 'audiobook',
      id: `${book.id}:${file.index}`,
      bookId: book.id,
      fileIndex: file.index,
      title: files.length > 1 ? `${book.title} (${file.index + 1}/${files.length})` : book.title,
      artist: book.author,
      album: book.title,
      duration: Math.round(durationMs / 1000),
      startAt: file.index === startFileIndex ? startSeconds : 0,
    }
  })
}
