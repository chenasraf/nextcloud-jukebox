import { onBeforeUnmount, onMounted, ref } from 'vue'
import playback from '@/composables/usePlayback'
import { useSidebar } from '@/composables/useSidebar'

/** The shortcuts help dialog is showing */
const helpOpen = ref(false)

/** Speed steps the + and − keys move between */
function stepSpeed(direction: 1 | -1) {
  const speeds = playback.speeds
  const index = speeds.indexOf(playback.speed.value)
  const next = speeds[Math.min(speeds.length - 1, Math.max(0, index + direction))]
  if (next !== undefined) playback.setSpeed(next)
}

/** Typing in a field, or a control that uses the key itself, keeps the key */
function isTyping(target: EventTarget | null): boolean {
  if (!(target instanceof HTMLElement)) return false
  if (target.isContentEditable) return true
  const tag = target.tagName
  if (tag === 'TEXTAREA' || tag === 'SELECT') return true
  if (tag === 'INPUT') {
    const type = (target as HTMLInputElement).type
    // Range sliders and checkboxes only take arrows and space while focused
    return !['button', 'submit', 'reset'].includes(type)
  }
  return false
}

/** Nextcloud's accessibility settings can turn keyboard shortcuts off for everyone's apps */
function shortcutsDisabled(): boolean {
  const ocp = (
    window as unknown as { OCP?: { Accessibility?: { disableKeyboardShortcuts?: () => boolean } } }
  ).OCP
  return ocp?.Accessibility?.disableKeyboardShortcuts?.() === true
}

/**
 * Player shortcuts across the whole app. Installed once, in App.vue.
 */
export function useKeyboardShortcuts() {
  const sidebar = useSidebar()

  const onKeyDown = (event: KeyboardEvent) => {
    if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.altKey) return
    if (isTyping(event.target) || shortcutsDisabled()) return
    // A button with focus keeps Space and Enter for itself
    if (
      (event.key === ' ' || event.key === 'Enter') &&
      (event.target as HTMLElement | null)?.closest?.('button, a, [role=button]')
    ) {
      return
    }

    const hasMedia = playback.currentMedia.value !== null
    let handled = true
    switch (event.key) {
      case ' ':
      case 'k':
      case 'K':
        if (hasMedia) playback.togglePlay()
        break
      case 'ArrowLeft':
        if (event.shiftKey) playback.prev()
        else playback.seekBy(-10)
        break
      case 'ArrowRight':
        if (event.shiftKey) playback.next()
        else playback.seekBy(10)
        break
      case '+':
      case '=':
        stepSpeed(1)
        break
      case '-':
      case '_':
        stepSpeed(-1)
        break
      case 'm':
      case 'M':
        playback.toggleMute()
        break
      case 'q':
      case 'Q':
        sidebar.toggle('queue')
        break
      case 'i':
      case 'I':
        sidebar.toggle('info')
        break
      case 'l':
      case 'L':
        if (sidebar.hasLyrics.value) sidebar.toggle('lyrics')
        break
      case '?':
        helpOpen.value = !helpOpen.value
        break
      case '/':
        // Some keyboards report Shift+/ as "/" with Shift held
        if (event.shiftKey) helpOpen.value = !helpOpen.value
        else handled = false
        break
      default:
        handled = false
    }
    if (handled) event.preventDefault()
  }

  onMounted(() => window.addEventListener('keydown', onKeyDown))
  onBeforeUnmount(() => window.removeEventListener('keydown', onKeyDown))
  return { helpOpen }
}

export function useShortcutsHelp() {
  return { helpOpen }
}
