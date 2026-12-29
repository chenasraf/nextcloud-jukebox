<template>
  <div
    class="pane-resize-handle"
    :class="[`pane-resize-handle--${pane}`, { 'pane-resize-handle--dragging': dragging }]"
    role="separator"
    aria-orientation="vertical"
    tabindex="0"
    :aria-label="spec.label"
    :title="t('jukebox', 'Drag to resize; double-click to reset')"
    :aria-valuenow="width ?? undefined"
    :aria-valuemin="spec.min"
    @pointerdown="start"
    @dblclick="reset"
    @keydown.left.prevent="nudge(-16)"
    @keydown.right.prevent="nudge(16)" />
</template>

<script lang="ts">
  import { computed, defineComponent, onBeforeUnmount, ref, type PropType, type Ref } from 'vue'
  import { t } from '@nextcloud/l10n'

  type Pane = 'navigation' | 'sidebar'

  interface PaneSpec {
    storageKey: string
    /** The custom property the stylesheet reads the width from */
    cssVar: string
    /** The pane element the handle sits in */
    selector: string
    min: number
    /** At most this wide, whatever room there is */
    max: number
    /** The edge the handle sits on: dragging right widens a pane on the left */
    edge: 'end' | 'start'
    label: string
  }

  /** The page between the two panes keeps at least this much room */
  const MIN_CONTENT = 360

  const SPECS: Record<Pane, PaneSpec> = {
    navigation: {
      storageKey: 'jukebox.navigationWidth',
      cssVar: '--jukebox-navigation-width',
      selector: '.app-navigation',
      min: 200,
      max: 600,
      edge: 'end',
      label: t('jukebox', 'Resize the navigation'),
    },
    sidebar: {
      storageKey: 'jukebox.sidebarWidth',
      cssVar: '--jukebox-sidebar-width',
      selector: '.app-sidebar',
      min: 280,
      max: Infinity,
      edge: 'start',
      label: t('jukebox', 'Resize the sidebar'),
    },
  }

  function apply(spec: PaneSpec, width: number | null) {
    const root = document.documentElement
    if (width === null) root.style.removeProperty(spec.cssVar)
    else root.style.setProperty(spec.cssVar, `${width}px`)
  }

  // Each pane's width is shared by every handle for it, and applied before
  // the panes first draw
  const widths = {} as Record<Pane, Ref<number | null>>
  for (const pane of Object.keys(SPECS) as Pane[]) {
    const spec = SPECS[pane]
    const stored = Number(localStorage.getItem(spec.storageKey))
    widths[pane] = ref(Number.isFinite(stored) && stored >= spec.min ? stored : null)
    apply(spec, widths[pane].value)
  }

  /**
   * Drags a pane's width. The stylesheet applies it only where the pane sits
   * beside the page; on small screens it covers the page instead.
   */
  export default defineComponent({
    name: 'PaneResizeHandle',
    props: {
      pane: { type: String as PropType<Pane>, required: true },
    },
    setup(props) {
      const spec = computed(() => SPECS[props.pane])
      const width = widths[props.pane]
      const dragging = ref(false)

      const maxWidth = () =>
        Math.max(spec.value.min, Math.min(spec.value.max, window.innerWidth - MIN_CONTENT))
      const set = (value: number) => {
        width.value = Math.round(Math.min(maxWidth(), Math.max(spec.value.min, value)))
        apply(spec.value, width.value)
      }
      const save = () => {
        if (width.value === null) localStorage.removeItem(spec.value.storageKey)
        else localStorage.setItem(spec.value.storageKey, String(width.value))
      }

      // The width is the distance from the pane's fixed edge to the pointer
      let fixedEdge = 0
      const move = (event: PointerEvent) =>
        set(spec.value.edge === 'end' ? event.clientX - fixedEdge : fixedEdge - event.clientX)
      const stop = () => {
        dragging.value = false
        window.removeEventListener('pointermove', move)
        window.removeEventListener('pointerup', stop)
        document.body.style.removeProperty('user-select')
        save()
      }
      const start = (event: PointerEvent) => {
        const pane = (event.currentTarget as HTMLElement).closest(spec.value.selector)
        if (!pane) return
        const box = pane.getBoundingClientRect()
        fixedEdge = spec.value.edge === 'end' ? box.left : box.right
        dragging.value = true
        // No text gets selected while dragging across the page
        document.body.style.setProperty('user-select', 'none')
        window.addEventListener('pointermove', move)
        window.addEventListener('pointerup', stop)
      }
      onBeforeUnmount(stop)

      // Arrow keys move the handle the way they point
      const nudge = (by: number) => {
        const pane = document.querySelector(spec.value.selector)
        const current = width.value ?? pane?.getBoundingClientRect().width ?? spec.value.min
        set(current + (spec.value.edge === 'end' ? by : -by))
        save()
      }
      const reset = () => {
        width.value = null
        apply(spec.value, null)
        save()
      }

      return { t, spec, width, dragging, start, nudge, reset }
    },
  })
</script>

<style scoped lang="scss">
  .pane-resize-handle {
    position: absolute;
    inset-block: 0;
    width: 8px;
    cursor: col-resize;
    z-index: 2000;
    touch-action: none;

    &--sidebar {
      inset-inline-start: -4px;
    }

    &--navigation {
      inset-inline-end: -4px;
    }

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
    .pane-resize-handle--sidebar {
      display: none;
    }
  }

  // Below this the navigation slides over the page instead of beside it
  @media (width < 1024px) {
    .pane-resize-handle--navigation {
      display: none;
    }
  }
</style>
