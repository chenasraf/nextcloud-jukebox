/**
 * Plain text of an HTML fragment, such as a podcast feed's description.
 * DOMParser builds an inert document: no scripts run and no resources load.
 */
export function htmlToText(html: string | null | undefined): string {
  if (!html) {
    return ''
  }
  const doc = new DOMParser().parseFromString(html, 'text/html')
  return (doc.body.textContent ?? '').replace(/\s+/g, ' ').trim()
}
