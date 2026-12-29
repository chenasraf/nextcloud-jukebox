import { markRaw, type Component } from 'vue'
import { axios } from '@/axios'
import { t } from '@nextcloud/l10n'
import Play from '@icons/Play.vue'
import SkipNext from '@icons/SkipNext.vue'
import PlaylistPlus from '@icons/PlaylistPlus.vue'
import PlaylistStar from '@icons/PlaylistStar.vue'
import ArrowCollapseUp from '@icons/ArrowCollapseUp.vue'
import ArrowCollapseDown from '@icons/ArrowCollapseDown.vue'
import ArrowUp from '@icons/ArrowUp.vue'
import ArrowDown from '@icons/ArrowDown.vue'
import Check from '@icons/Check.vue'
import Undo from '@icons/Undo.vue'
import { groupMoves, type MoveDirection } from '@/utils/reorder'
import playback, { type Playable } from '@/composables/usePlayback'
import { useAddToPlaylist, type PlaylistTarget } from '@/composables/useAddToPlaylist'
import type { SelectionAction } from '@/composables/useSelection'

/**
 * Play, Play next and Add to queue for selected items, in the list's order
 *
 * @param toPlayable How the player plays each item
 */
export function queueActions<T>(toPlayable: (item: T) => Playable | null): SelectionAction<T>[] {
  const playables = (items: T[]) => items.map(toPlayable).filter((p): p is Playable => p !== null)
  return [
    {
      id: 'play',
      label: t('jukebox', 'Play'),
      icon: markRaw(Play),
      run: (items) => {
        const list = playables(items)
        if (list.length) playback.overwriteQueue(list, 0)
      },
    },
    {
      id: 'play-next',
      label: t('jukebox', 'Play next'),
      icon: markRaw(SkipNext),
      // Each goes straight after what's playing, so the last goes in first
      run: (items) => {
        for (const item of playables(items).reverse()) playback.addAsNext(item)
      },
    },
    {
      id: 'add-to-queue',
      label: t('jukebox', 'Add to queue'),
      icon: markRaw(PlaylistPlus),
      run: (items) => playback.addToQueue(playables(items)),
    },
  ]
}

/** Add to playlist… for selected items, asking which playlist */
export function playlistAction<T>(
  toTarget: (item: T) => PlaylistTarget | null,
): SelectionAction<T> {
  return {
    id: 'add-to-playlist',
    label: t('jukebox', 'Add to playlist…'),
    icon: markRaw(PlaylistStar),
    run: (items) => {
      const targets = items.map(toTarget).filter((x): x is PlaylistTarget => x !== null)
      if (targets.length) useAddToPlaylist().addToPlaylist(targets)
    },
  }
}

/** Runs a request for each item, a few at a time, and fails if any did */
export async function forEachItem<T>(items: T[], each: (item: T) => Promise<unknown>) {
  const results = []
  for (let i = 0; i < items.length; i += 4) {
    results.push(...(await Promise.allSettled(items.slice(i, i + 4).map(each))))
  }
  if (results.some((r) => r.status === 'rejected')) {
    throw new Error('Some of the selected items failed')
  }
}

/** Something picked, as the resolve endpoint names it */
export interface MediaPick {
  type: string
  id: string | number
}

interface Resolved {
  type: string
  media: Record<string, unknown> & { id: number | string }
}

/** What picked things hold, ready to play or put in a playlist, in order */
async function resolve(picks: MediaPick[]): Promise<Resolved[]> {
  if (!picks.length) return []
  const res = await axios.post('/media/resolve', { items: picks })
  return res.data.items ?? []
}

// A chapter plays as part of its audiobook
const asPlayable = (entry: Resolved): Playable =>
  ({ ...entry.media, type: entry.type === 'chapter' ? 'audiobook' : entry.type }) as Playable
// A station goes in a playlist by its Radio Browser UUID
const asTarget = (entry: Resolved): PlaylistTarget => ({
  type: entry.type as PlaylistTarget['type'],
  id: entry.type === 'radio' ? String(entry.media.remoteUuid) : entry.media.id,
})

/**
 * Play, Play next, Add to queue and Add to playlist… for things that hold
 * others, such as albums, artists and audiobooks, or search results: each is
 * looked up as what it holds, in the order they show
 */
export function pickActions<T>(toPick: (item: T) => MediaPick | null): SelectionAction<T>[] {
  const lookUp = (items: T[]) =>
    resolve(items.map(toPick).filter((p): p is MediaPick => p !== null))
  return [
    {
      id: 'play',
      label: t('jukebox', 'Play'),
      icon: markRaw(Play),
      run: async (items) => {
        const list = (await lookUp(items)).map(asPlayable)
        if (list.length) playback.overwriteQueue(list, 0)
      },
    },
    {
      id: 'play-next',
      label: t('jukebox', 'Play next'),
      icon: markRaw(SkipNext),
      run: async (items) => {
        for (const item of (await lookUp(items)).map(asPlayable).reverse()) playback.addAsNext(item)
      },
    },
    {
      id: 'add-to-queue',
      label: t('jukebox', 'Add to queue'),
      icon: markRaw(PlaylistPlus),
      run: async (items) => playback.addToQueue((await lookUp(items)).map(asPlayable)),
    },
    {
      id: 'add-to-playlist',
      label: t('jukebox', 'Add to playlist…'),
      icon: markRaw(PlaylistStar),
      run: async (items) => {
        const targets = (await lookUp(items)).map(asTarget)
        if (targets.length) useAddToPlaylist().addToPlaylist(targets)
      },
    },
  ]
}

/**
 * Move to top, up, down and to bottom for the selected items of a list that
 * keeps an order, such as a playlist or the queue. The items stay selected,
 * so they can be moved again.
 *
 * @param placeOf Where an item is in the list now
 * @param length How long the list is
 * @param apply Makes the moves, each seeing the list as the ones before left it
 */
export function moveActions<T>(
  placeOf: (item: T) => number,
  length: () => number,
  apply: (moves: [number, number][]) => unknown,
): SelectionAction<T>[] {
  const make = (id: MoveDirection, label: string, icon: Component): SelectionAction<T> => ({
    id: `move-${id}`,
    label,
    icon: markRaw(icon),
    keepSelection: true,
    run: (items) => {
      const moves = groupMoves(items.map(placeOf), id, length())
      if (moves.length) return apply(moves)
    },
  })
  return [
    make('top', t('jukebox', 'Move to top'), ArrowCollapseUp),
    make('up', t('jukebox', 'Move up'), ArrowUp),
    make('down', t('jukebox', 'Move down'), ArrowDown),
    make('bottom', t('jukebox', 'Move to bottom'), ArrowCollapseDown),
  ]
}

/** Something that keeps whether it was played: a podcast episode or an audiobook chapter */
export type MarkTarget =
  | { kind: 'episode'; id: number | string }
  | { kind: 'chapter'; bookId: number | string; position: number }

/**
 * Mark as played and Mark as unplayed for the episodes and chapters among the
 * selected items; anything else selected, such as songs, is left as it is
 *
 * @param toMark What each item marks, or null for one that keeps no played state
 */
export function markActions<T>(toMark: (item: T) => MarkTarget | null): SelectionAction<T>[] {
  const mark = (played: boolean) => async (items: T[]) => {
    const targets = items.map(toMark).filter((m): m is MarkTarget => m !== null)
    await forEachItem(
      targets.filter((m) => m.kind === 'episode'),
      (target) => axios.post(`/podcasts/episodes/${target.id}/played`, { played, upToHere: false }),
    )
    // One at a time, in book order: marking one can move your place in its book
    const chapters = targets
      .filter((m): m is Extract<MarkTarget, { kind: 'chapter' }> => m.kind === 'chapter')
      .sort((a, b) => String(a.bookId).localeCompare(String(b.bookId)) || a.position - b.position)
    for (const chapter of chapters) {
      await axios.post(`/audiobooks/${chapter.bookId}/chapters/${chapter.position}/listened`, {
        listened: played,
        upToHere: false,
      })
    }
  }
  return [
    { id: 'played', label: t('jukebox', 'Mark as played'), icon: markRaw(Check), run: mark(true) },
    {
      id: 'unplayed',
      label: t('jukebox', 'Mark as unplayed'),
      icon: markRaw(Undo),
      run: mark(false),
    },
  ]
}
