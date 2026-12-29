import { computed } from 'vue'
import { showError } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { axios } from '@/axios'
import { usePodcastCache } from '@/composables/usePodcastCache'
import type { PodcastSubscription } from '@/models/media'

type Change = Partial<Pick<PodcastSubscription, 'favorited' | 'groups' | 'notify_new_episodes'>>

/**
 * Writes the change onto every loaded copy of the podcast: the Podcasts page
 * and a podcast's own page each hold their own object for it.
 */
function apply(sub: PodcastSubscription, change: Change) {
  const cache = usePodcastCache()
  const copies = [sub, cache.podcasts.value[sub.id], ...(cache.subscriptions.value ?? [])]
  for (const copy of copies) {
    if (copy?.id === sub.id) Object.assign(copy, change)
  }
}

const nameOf = (sub: PodcastSubscription) => sub.title || t('jukebox', 'this podcast')

/** Stars or unstars a podcast; the star changes straight away and changes back if saving fails */
export async function setPodcastFavorite(sub: PodcastSubscription, favorited: boolean) {
  apply(sub, { favorited })
  try {
    await axios.put(`/podcasts/subscriptions/${sub.id}`, { favorited })
  } catch (err) {
    console.error('Failed to favorite podcast:', err)
    apply(sub, { favorited: !favorited })
    const title = nameOf(sub)
    showError(
      favorited
        ? t('jukebox', 'Couldn’t add {title} to your favorites', { title }, { escape: false })
        : t('jukebox', 'Couldn’t remove {title} from your favorites', { title }, { escape: false }),
    )
  }
}

/** Turns new-episode notifications on or off for a podcast; they're opt-in */
export async function setPodcastNotify(sub: PodcastSubscription, notify: boolean) {
  apply(sub, { notify_new_episodes: notify })
  try {
    await axios.put(`/podcasts/subscriptions/${sub.id}`, { notifyNewEpisodes: notify })
  } catch (err) {
    console.error('Failed to change podcast notifications:', err)
    apply(sub, { notify_new_episodes: !notify })
    showError(
      t(
        'jukebox',
        'Couldn’t change the notifications for {title}',
        { title: nameOf(sub) },
        { escape: false },
      ),
    )
  }
}

/** Saves the podcast's groups, for GroupsDialog's `save` */
export function podcastGroupsSaver(sub: PodcastSubscription) {
  return async (groups: string[]): Promise<string[]> => {
    const res = await axios.put(`/podcasts/subscriptions/${sub.id}`, { groups })
    const saved: string[] = res.data.groups ?? groups
    apply(sub, { groups: saved })
    return saved
  }
}

/** Every group the listener has put a podcast in, A to Z */
export function usePodcastGroups() {
  const cache = usePodcastCache()
  return computed(() =>
    [...new Set((cache.subscriptions.value ?? []).flatMap((s) => s.groups ?? []))].sort((a, b) =>
      a.localeCompare(b),
    ),
  )
}
