import { ref } from 'vue'
import type { PodcastEpisode, PodcastSubscription } from '@/models/media'

/** How the Podcasts page arranges its two sections on wider screens */
export interface PodcastsView {
  podcasts_layout: 'columns' | 'stacked'
  podcasts_order: 'podcasts-first' | 'episodes-first'
}

/*
 * Podcast data the pages have loaded, kept for the browser session so coming
 * back to a page shows it at once while a fresh copy loads. Memory only: a
 * reload starts fresh, and episode descriptions are too large for storage.
 *
 * null means "never loaded", as opposed to an empty list.
 */
const subscriptions = ref<PodcastSubscription[] | null>(null)
const nextEpisodes = ref<PodcastEpisode[] | null>(null)
const podcasts = ref<Record<number, PodcastSubscription>>({})
const episodesByPodcast = ref<Record<number, PodcastEpisode[]>>({})
const view = ref<PodcastsView>({ podcasts_layout: 'columns', podcasts_order: 'podcasts-first' })

export function usePodcastCache() {
  return { subscriptions, nextEpisodes, podcasts, episodesByPodcast, view }
}
