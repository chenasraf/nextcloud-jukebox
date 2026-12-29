/*
 * Text cut short by an ellipsis or a line clamp shows in full on hover. The
 * title is set only while the text is actually cut, so short names don't get a
 * tooltip that repeats them, and it follows the text when it changes.
 */

/** Titles this helper set, as opposed to ones the page set itself */
const OWN = 'data-clipped-title'

function clips(element: HTMLElement): boolean {
  const style = getComputedStyle(element)
  const clamped = style.webkitLineClamp !== 'none' && style.webkitLineClamp !== ''
  return style.textOverflow === 'ellipsis' || clamped
}

function isCut(element: HTMLElement): boolean {
  return (
    element.scrollWidth > element.clientWidth + 1 || element.scrollHeight > element.clientHeight + 1
  )
}

function update(element: HTMLElement) {
  const ours = element.hasAttribute(OWN)
  if (element.hasAttribute('title') && !ours) return
  const text = element.innerText.trim()
  if (text && isCut(element)) {
    if (element.getAttribute('title') !== text) element.setAttribute('title', text)
    element.setAttribute(OWN, '')
  } else if (ours) {
    element.removeAttribute('title')
    element.removeAttribute(OWN)
  }
}

export function installClippedTitles(root: HTMLElement = document.body) {
  root.addEventListener(
    'mouseover',
    (event) => {
      // The text may sit a few levels inside what the pointer is over
      let element = event.target instanceof HTMLElement ? event.target : null
      for (let depth = 0; element && depth < 4; depth++, element = element.parentElement) {
        if (clips(element)) {
          update(element)
          return
        }
      }
    },
    { passive: true },
  )
}
