import playback from '@/composables/usePlayback'

export type PlayState = 'playing' | 'paused' | null

/** Enough of an item to tell whether it's the one playing */
export interface PlayableRef {
  type: string
  id: unknown
  remoteUuid?: unknown
  bookId?: unknown
  fileIndex?: unknown
  startAt?: unknown
  endAt?: unknown
}

/**
 * A chapter is a stretch of a book's file, queued under ids that differ by
 * where it came from, or played as part of the whole file: it's playing when
 * the player is inside that stretch of that file.
 */
function isChapter(item: PlayableRef): item is PlayableRef & { startAt: number; endAt: number } {
  return (
    item.type === 'audiobook' && typeof item.startAt === 'number' && typeof item.endAt === 'number'
  )
}

/** Whether this item is the one in the player, playing or paused */
export function isNowPlaying(item: PlayableRef | null | undefined): boolean {
  const media = playback.currentMedia.value
  if (!item || !media || media.type !== item.type) return false
  if (isChapter(item)) {
    if (String(media.bookId) !== String(item.bookId) || media.fileIndex !== item.fileIndex) {
      return false
    }
    const at = playback.currentTime.value
    return at >= item.startAt && at < item.endAt
  }
  // A station keeps its radio-browser id when it's saved while playing; its own id changes
  if (item.type === 'radio' && item.remoteUuid != null) {
    return String(media.remoteUuid) === String(item.remoteUuid)
  }
  return String(media.id) === String(item.id)
}

export function playStateOf(item: PlayableRef | null | undefined): PlayState {
  if (!isNowPlaying(item)) return null
  return playback.isPlaying.value ? 'playing' : 'paused'
}

/** How far into this item the player is, in seconds, while it's the one playing */
export function liveElapsed(item: PlayableRef | null | undefined): number | null {
  if (!item || !isNowPlaying(item)) return null
  const start = typeof item.startAt === 'number' ? item.startAt : 0
  return Math.max(0, playback.currentTime.value - start)
}
