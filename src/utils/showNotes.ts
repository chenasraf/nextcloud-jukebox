import DOMPurify from 'dompurify'

/**
 * Show notes are HTML from the podcast's feed, so they're cleaned before they
 * reach the page: scripts, styles, forms and embeds go. Images go too, since
 * Nextcloud's content policy blocks images from other sites anyway. Links open
 * in a new tab, without telling the other site where they came from.
 */
const purifier = DOMPurify()
purifier.addHook('afterSanitizeAttributes', (node) => {
  if (node.tagName === 'A') {
    node.setAttribute('target', '_blank')
    node.setAttribute('rel', 'noopener noreferrer nofollow')
  }
})

export function sanitizeShowNotes(html: string): string {
  return purifier.sanitize(html, {
    FORBID_TAGS: [
      'img',
      'picture',
      'source',
      'video',
      'audio',
      'iframe',
      'object',
      'embed',
      'style',
      'form',
      'input',
      'button',
      'svg',
      'math',
    ],
    FORBID_ATTR: ['style', 'class', 'id'],
  })
}
