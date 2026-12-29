/*
 * Right-clicking an item opens its own "⋯" menu, the same one its menu button
 * opens, at the pointer. Items are Nextcloud list rows and anything marked
 * `data-context-menu`. Shift+right-click, text fields and things without a
 * menu keep the browser's own menu.
 */

/** Where an item starts: its menu button is the first one inside */
const ITEM = '[data-context-menu], .list-item__wrapper'
const TOGGLE = '.action-item__menutoggle'

function menuButton(item: Element): HTMLElement | null {
  // A nested item's menu belongs to that item, not the one around it
  for (const toggle of item.querySelectorAll<HTMLElement>(TOGGLE)) {
    if (toggle.closest(ITEM) === item) return toggle
  }
  return null
}

function isTextField(target: Element): boolean {
  return !!target.closest('input, textarea, select, [contenteditable=""], [contenteditable="true"]')
}

/**
 * Opens the menu at a point on the screen. Nextcloud's menus open from their
 * button and can't be pointed elsewhere, so the button's popover anchor is
 * shrunk to a dot at the pointer while the menu is open: a transform, which
 * leaves the layout around it alone.
 */
function openAt(toggle: HTMLElement, x: number, y: number) {
  const anchor = toggle.closest<HTMLElement>('.v-popper') ?? toggle
  anchor.style.removeProperty('transform')
  const box = anchor.getBoundingClientRect()
  const place = (dx: number) => {
    anchor.style.transformOrigin = '0 0'
    anchor.style.transform = `translate(${x - box.left + dx}px, ${y - box.top}px) scale(0)`
  }
  place(0)

  const restore = () => {
    anchor.style.removeProperty('transform')
    anchor.style.removeProperty('transform-origin')
  }
  const watcher = new MutationObserver(() => {
    if (toggle.getAttribute('aria-expanded') !== 'true') {
      watcher.disconnect()
      restore()
    }
  })
  watcher.observe(toggle, { attributes: true, attributeFilter: ['aria-expanded'] })

  toggle.click()

  // The menu centres under its anchor: once it's drawn and its width known, move
  // the dot so the menu's left edge sits at the pointer, as context menus do
  requestAnimationFrame(() =>
    requestAnimationFrame(() => {
      const id = toggle.getAttribute('aria-controls')
      const menu = id ? document.getElementById(id)?.closest('.v-popper__popper') : null
      if (!menu || toggle.getAttribute('aria-expanded') !== 'true') return
      place(menu.getBoundingClientRect().width / 2)
      // The popover places itself again on resize, keeping inside the window
      window.dispatchEvent(new Event('resize'))
    }),
  )
}

function open(toggle: HTMLElement, event: MouseEvent) {
  // A context-menu key press has no pointer position: open from the button
  if (event.clientX === 0 && event.clientY === 0) toggle.click()
  else openAt(toggle, event.clientX, event.clientY)
}

export function installContextMenus(root: HTMLElement = document.body) {
  root.addEventListener('contextmenu', (event) => {
    if (event.shiftKey || !(event.target instanceof Element) || isTextField(event.target)) return
    const item = event.target.closest(ITEM)
    if (!item) return

    const toggle = menuButton(item)
    if (toggle) {
      event.preventDefault()
      open(toggle, event)
      return
    }
    // List rows draw their menu button only while hovered or focused, which a
    // long press on a touch screen isn't: focus the row, then look again
    const row = item.matches('.list-item__wrapper')
      ? item.querySelector<HTMLElement>('.list-item')
      : null
    if (row) {
      event.preventDefault()
      row.focus()
      requestAnimationFrame(() => {
        const shown = menuButton(item)
        if (shown) open(shown, event)
      })
    }
  })
}
