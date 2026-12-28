import { generateUrl } from '@nextcloud/router'

/**
 * The Files app, opened on a folder of the user's storage. Paths are stored as
 * /<user>/files/<path in their storage>; a file's path opens its folder.
 */
export function filesUrl(path: unknown, isFolder = false): string | null {
  if (typeof path !== 'string' || path.trim() === '') return null
  const inStorage = path.replace(/^\/[^/]+\/files(?=\/|$)/, '') || '/'
  const folder = isFolder ? inStorage : inStorage.slice(0, inStorage.lastIndexOf('/')) || '/'
  return generateUrl('/apps/files/') + '?dir=' + encodeURIComponent(folder)
}
