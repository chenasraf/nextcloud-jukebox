import { markRaw } from 'vue'
import { t } from '@nextcloud/l10n'
import Play from '@icons/Play.vue'
import SkipNext from '@icons/SkipNext.vue'
import PlaylistPlus from '@icons/PlaylistPlus.vue'
import PlaylistStar from '@icons/PlaylistStar.vue'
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
export function playlistAction<T>(toTarget: (item: T) => PlaylistTarget | null): SelectionAction<T> {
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
