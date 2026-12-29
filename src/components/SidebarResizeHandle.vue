<template>
  <div
    class="sidebar-resize-handle"
    :class="{ 'sidebar-resize-handle--dragging': dragging }"
    role="separator"
    aria-orientation="vertical"
    tabindex="0"
    :aria-label="t('jukebox', 'Resize the sidebar')"
    :title="t('jukebox', 'Drag to resize; double-click to reset')"
    :aria-valuenow="width ?? undefined"
    :aria-valuemin="MIN_WIDTH"
    @pointerdown="start"
    @dblclick="reset"
    @keydown.left.prevent="nudge(16)"
    @keydown.right.prevent="nudge(-16)" />
</template>

<script lang="ts">
  import { defineComponent, onBeforeUnmount, ref } from 'vue'
  import { t } from '@nextcloud/l10n'

  const STORAGE_KEY = 'jukebox.sidebarWidth'
  const MIN_WIDTH = 280
  /** The page keeps at least this much room */
  const MIN_CONTENT = 360

  const maxWidth = () => Math.max(MIN_WIDTH, window.innerWidth - MIN_CONTENT)

  /**
   * The sidebar's width is Nextcloud's --app-sidebar-width; the stylesheet
   * applies this one above phone width only, where the sidebar covers the page.
   */
  function apply(width: number | null) {
    const root = document.documentElement
    if (width === null) root.style.removeProperty('--jukebox-sidebar-width')
    else root.style.setProperty('--jukebox-sidebar-width', `${width}px`)
  }

  const stored = Number(localStorage.getItem(STORAGE_KEY))
  const width = ref<number | null>(Number.isFinite(stored) && stored >= MIN_WIDTH ? stored : null)
  apply(width.value)

  export default defineComponent({
    name: 'SidebarResizeHandle',
    setup() {
      const dragging = ref(false)

      const set = (value: number) => {
        width.value = Math.round(Math.min(maxWidth(), Math.max(MIN_WIDTH, value)))
        apply(width.value)
      }
      const save = () => {
        if (width.value === null) localStorage.removeItem(STORAGE_KEY)
        else localStorage.setItem(STORAGE_KEY, String(width.value))
      }

      // The sidebar sits at the window's end, so its width is the distance from the pointer to it
      let sidebarEnd = 0
      const move = (event: PointerEvent) => set(sidebarEnd - event.clientX)
      const stop = () => {
        dragging.value = false
        window.removeEventListener('pointermove', move)
        window.removeEventListener('pointerup', stop)
        document.body.style.removeProperty('user-select')
        save()
      }
      const start = (event: PointerEvent) => {
        const sidebar = (event.currentTarget as HTMLElement).closest('.app-sidebar')
        if (!sidebar) return
        sidebarEnd = sidebar.getBoundingClientRect().right
        dragging.value = true
        // No text gets selected while dragging across the page
        document.body.style.setProperty('user-select', 'none')
        window.addEventListener('pointermove', move)
        window.addEventListener('pointerup', stop)
      }
      onBeforeUnmount(stop)

      const nudge = (by: number) => {
        const sidebar = document.querySelector('.jukebox-sidebar')
        set((width.value ?? sidebar?.getBoundingClientRect().width ?? MIN_WIDTH) + by)
        save()
      }
      const reset = () => {
        width.value = null
        apply(null)
        save()
      }

      return { t, width, dragging, start, nudge, reset, MIN_WIDTH }
    },
  })
</script>

<style scoped lang="scss">
  .sidebar-resize-handle {
    position: absolute;
    inset-block: 0;
    inset-inline-start: -4px;
    width: 8px;
    cursor: col-resize;
    z-index: 2000;
    touch-action: none;

    &::after {
      content: '';
      position: absolute;
      inset-block: 0;
      inset-inline-start: 3px;
      width: 2px;
      background: transparent;
      transition: background 0.15s;
    }

    &:hover::after,
    &:focus-visible::after,
    &--dragging::after {
      background: var(--color-primary-element);
    }
  }

  // Phones: the sidebar covers the page, so there's nothing to resize
  @media (max-width: 512px) {
    .sidebar-resize-handle {
      display: none;
    }
  }
</style>
