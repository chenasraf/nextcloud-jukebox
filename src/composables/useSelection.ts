import {
  computed,
  onBeforeUnmount,
  ref,
  shallowRef,
  watch,
  type Component,
  type ComputedRef,
  type Ref,
} from 'vue'

/** Something the selection bar can do with what's selected */
export interface SelectionAction<T> {
  id: string
  label: string
  icon: Component
  run: (items: T[]) => unknown
  /** Shown in the error color, e.g. removing things */
  danger?: boolean
  /** Leave the items selected afterwards, e.g. to do something else with them */
  keepSelection?: boolean
}

export interface Selection<T> {
  /** The keys of the selected items */
  keys: Ref<Set<string>>
  count: ComputedRef<number>
  /** The selected items, in the list's order */
  items: ComputedRef<T[]>
  /** Any item is selected: a plain click then selects too */
  active: ComputedRef<boolean>
  isSelected: (key: string) => boolean
  /**
   * Selects or deselects one item; with `range`, everything between it and the
   * item last chosen takes that item's new state
   */
  toggle: (key: string, range?: boolean) => void
  selectAll: () => void
  clear: () => void
}

interface Registered {
  selection: Selection<unknown>
  actions: ComputedRef<SelectionAction<unknown>[]>
}

/** The selections on the page; the bar shows whichever has items */
const registered = shallowRef<Registered[]>([])

/** What the selection bar in App.vue shows */
export const activeSelection = computed(
  () => registered.value.find((r) => r.selection.count.value > 0) ?? null,
)

/**
 * A selection over a list, for picking several items and acting on them
 * together. Pages register it with the actions that make sense for them.
 *
 * @param items The list, in the order it shows
 * @param keyOf Each item's key, unique in the list
 */
export function useSelection<T>(items: () => T[], keyOf: (item: T) => string): Selection<T> {
  const keys = ref(new Set<string>())
  let anchor: string | null = null

  const order = computed(() => items().map(keyOf))
  // An item that's gone, e.g. removed or filtered out, can't stay selected
  watch(order, (now) => {
    const present = new Set(now)
    if ([...keys.value].some((k) => !present.has(k))) {
      keys.value = new Set([...keys.value].filter((k) => present.has(k)))
    }
  })

  const toggle = (key: string, range = false) => {
    const next = new Set(keys.value)
    const select = !next.has(key)
    const list = order.value
    const from = anchor === null ? -1 : list.indexOf(anchor)
    const to = list.indexOf(key)
    if (range && from !== -1 && to !== -1) {
      for (let i = Math.min(from, to); i <= Math.max(from, to); i++) {
        if (select) next.add(list[i]!)
        else next.delete(list[i]!)
      }
    } else if (select) {
      next.add(key)
    } else {
      next.delete(key)
    }
    anchor = key
    keys.value = next
  }

  const selection: Selection<T> = {
    keys,
    count: computed(() => keys.value.size),
    items: computed(() => items().filter((item) => keys.value.has(keyOf(item)))),
    active: computed(() => keys.value.size > 0),
    isSelected: (key) => keys.value.has(key),
    toggle,
    selectAll: () => {
      keys.value = new Set(order.value)
    },
    clear: () => {
      keys.value = new Set()
      anchor = null
    },
  }
  return selection
}

/**
 * Shows a selection's actions in the selection bar while the page is open.
 * Selecting in one list of a page clears the page's other selections.
 */
export function registerSelection<T>(
  selection: Selection<T>,
  actions: ComputedRef<SelectionAction<T>[]>,
) {
  const entry = { selection, actions } as unknown as Registered
  registered.value = [...registered.value, entry]

  const stopWatch = watch(selection.active, (active) => {
    if (!active) return
    for (const other of registered.value) {
      if (other !== entry) other.selection.clear()
    }
  })
  const onKey = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && selection.active.value) selection.clear()
  }
  window.addEventListener('keydown', onKey)

  onBeforeUnmount(() => {
    stopWatch()
    window.removeEventListener('keydown', onKey)
    registered.value = registered.value.filter((r) => r !== entry)
  })
}
