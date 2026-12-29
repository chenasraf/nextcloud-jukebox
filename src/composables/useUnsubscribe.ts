import { showConfirmation, showError } from '@nextcloud/dialogs'
import { n, t } from '@nextcloud/l10n'
import { axios } from '@/axios'
import { usePodcastCache } from '@/composables/usePodcastCache'
import type { PodcastSubscription } from '@/models/media'

/**
 * Asks, then unsubscribes from a podcast
 *
 * @return Whether it was unsubscribed
 */
export async function unsubscribe(sub: PodcastSubscription): Promise<boolean> {
  const title = sub.title || t('jukebox', 'this podcast')
  const confirmed = await showConfirmation({
    name: t('jukebox', 'Unsubscribe from {title}?', { title }, { escape: false }),
    text: t(
      'jukebox',
      'New episodes stop arriving. Your listening progress is kept if you subscribe again.',
    ),
    labelConfirm: t('jukebox', 'Unsubscribe'),
    labelReject: t('jukebox', 'Cancel'),
    severity: 'warning',
  })
  if (!confirmed) return false

  try {
    await axios.delete(`/podcasts/subscriptions/${sub.id}`)
  } catch (err) {
    console.error('Failed to unsubscribe:', err)
    showError(t('jukebox', 'Could not unsubscribe from {title}', { title }, { escape: false }))
    return false
  }

  // Pages showing the podcast from the cache stop showing it straight away
  const cache = usePodcastCache()
  if (cache.subscriptions.value) {
    cache.subscriptions.value = cache.subscriptions.value.filter((s) => s.id !== sub.id)
  }
  delete cache.podcasts.value[sub.id]
  delete cache.episodesByPodcast.value[sub.id]
  return true
}

/**
 * Asks once, then unsubscribes from several podcasts
 *
 * @return The podcasts unsubscribed from
 */
export async function unsubscribeMany(subs: PodcastSubscription[]): Promise<PodcastSubscription[]> {
  if (subs.length === 1) return (await unsubscribe(subs[0]!)) ? subs : []
  const confirmed = await showConfirmation({
    name: n(
      'jukebox',
      'Unsubscribe from %n podcast?',
      'Unsubscribe from %n podcasts?',
      subs.length,
    ),
    text: t(
      'jukebox',
      'New episodes stop arriving. Your listening progress is kept if you subscribe again.',
    ),
    labelConfirm: t('jukebox', 'Unsubscribe'),
    labelReject: t('jukebox', 'Cancel'),
    severity: 'warning',
  })
  if (!confirmed) return []

  const done: PodcastSubscription[] = []
  for (const sub of subs) {
    try {
      await axios.delete(`/podcasts/subscriptions/${sub.id}`)
      done.push(sub)
    } catch (err) {
      console.error('Failed to unsubscribe:', err)
    }
  }
  const cache = usePodcastCache()
  const gone = new Set(done.map((s) => s.id))
  if (cache.subscriptions.value) {
    cache.subscriptions.value = cache.subscriptions.value.filter((s) => !gone.has(s.id))
  }
  for (const id of gone) {
    delete cache.podcasts.value[id]
    delete cache.episodesByPodcast.value[id]
  }
  if (done.length < subs.length) {
    showError(t('jukebox', 'Couldn’t unsubscribe from some of them'))
  }
  return done
}
