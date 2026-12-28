import { axios } from '@/axios'
import type { AudiobookDetails, AudiobookSummary } from '@/models/media'
import type { Playable } from '@/composables/usePlayback'

/** This close to the end, a book counts as finished: closing credits rarely get played out */
const FINISHED_WITHIN_MS = 30_000

export type ListeningState =
  | { kind: 'new' }
  | { kind: 'finished' }
  | { kind: 'started'; chapterIndex: number; chapterOffsetMs: number }

/** Whether the book is unstarted, finished, or somewhere in a chapter */
export function listeningState(details: AudiobookDetails): ListeningState {
  const { progress, chapters, book } = details
  if (!progress) {
    return { kind: 'new' }
  }
  if (progress.bookPositionMs >= book.duration * 1000 - FINISHED_WITHIN_MS) {
    return { kind: 'finished' }
  }
  let chapterIndex = chapters.findIndex((c) => c.fileIndex === progress.fileIndex)
  if (chapterIndex === -1) {
    return { kind: 'new' }
  }
  chapters.forEach((c, i) => {
    if (c.fileIndex === progress.fileIndex && c.startMs <= progress.positionMs) {
      chapterIndex = i
    }
  })
  return {
    kind: 'started',
    chapterIndex,
    chapterOffsetMs: progress.positionMs - chapters[chapterIndex]!.startMs,
  }
}

/** Share of the book listened to, 0–1, or null when never started */
export function progressFraction(book: AudiobookSummary): number | null {
  if (book.progressMs === null || book.duration <= 0) {
    return null
  }
  return Math.min(1, book.progressMs / (book.duration * 1000))
}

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
