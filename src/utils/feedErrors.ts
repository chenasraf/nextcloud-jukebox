import { t } from '@nextcloud/l10n'
import type { FeedErrorReason } from '@/models/media'

/** A plain explanation of why a podcast feed couldn't be read */
export function feedErrorText(reason: FeedErrorReason | null | undefined): string {
  switch (reason) {
    case 'unreachable':
      return t(
        'jukebox',
        'Your Nextcloud server couldn’t connect to the podcast’s website. The site may be down, or it may be blocking your server.',
      )
    case 'timeout':
      return t('jukebox', 'The podcast’s website took too long to answer. Try again later.')
    case 'host_not_found':
      return t(
        'jukebox',
        'The podcast’s website address doesn’t exist anymore. The podcast may have moved or ended.',
      )
    case 'not_found':
      return t(
        'jukebox',
        'The feed is no longer at this address. The podcast may have moved or ended; search for it to find its new feed.',
      )
    case 'denied':
      return t('jukebox', 'The podcast’s website refused to share the feed.')
    case 'server_error':
      return t(
        'jukebox',
        'The podcast’s website ran into a problem while sending the feed. Try again later.',
      )
    case 'not_a_feed':
      return t(
        'jukebox',
        'This address doesn’t lead to a podcast feed anymore. The podcast may have moved; search for it to find its new feed.',
      )
    case 'secure_connection':
      return t('jukebox', 'A secure connection to the podcast’s website couldn’t be made.')
    case 'no_public_feed':
      return t(
        'jukebox',
        'This podcast plays only in Apple Podcasts, so it has no feed Jukebox can subscribe to.',
      )
    default:
      return t('jukebox', 'The feed couldn’t be read.')
  }
}
