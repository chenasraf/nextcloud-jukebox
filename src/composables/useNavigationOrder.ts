import { computed, ref, type ComputedRef } from 'vue'
import { showError } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { axios } from '@/axios'

export interface NavSection {
  id: string
  items: { id: string }[]
}

/** `section:page,page;section:page`, as the server keeps it */
type Order = [string, string[]][]

const parse = (value: string): Order =>
  value
    .split(';')
    .filter(Boolean)
    .map((group) => {
      const [section = '', pages = ''] = group.split(':')
      return [section, pages.split(',').filter(Boolean)]
    })

const serialize = (order: Order) =>
  order.map(([section, pages]) => `${section}:${pages.join(',')}`).join(';')

const saved = ref('')
let loaded: Promise<void> | null = null

function load(): Promise<void> {
  loaded ??= axios
    .get('/settings')
    .then((res) => {
      const value = res.data?.navigation_order
      // A drag made while the settings were loading wins
      if (typeof value === 'string' && !saved.value) saved.value = value
    })
    .catch((err) => {
      console.error('Failed to load the navigation order:', err)
      loaded = null
    })
  return loaded
}

/**
 * The navigation's sections in the listener's order. Sections and pages the
 * saved order doesn't name keep their default place, so a page added to the
 * app shows up without a reset.
 */
function arrange<S extends NavSection>(defaults: S[], order: Order): S[] {
  const rank = (ids: string[], id: string, fallback: number) => {
    const i = ids.indexOf(id)
    return i === -1 ? ids.length + fallback : i
  }
  const sectionIds = order.map(([id]) => id)
  const pagesOf = new Map(order)
  return defaults
    .map((section, i) => ({ section, key: rank(sectionIds, section.id, i) }))
    .sort((a, b) => a.key - b.key)
    .map(({ section }) => {
      const ids = pagesOf.get(section.id) ?? []
      const items = section.items
        .map((item, i) => ({ item, key: rank(ids, item.id, i) }))
        .sort((a, b) => a.key - b.key)
        .map(({ item }) => item)
      return { ...section, items }
    })
}

const move = <T>(list: T[], from: number, gap: number): T[] => {
  const next = [...list]
  const [moved] = next.splice(from, 1)
  next.splice(gap > from ? gap - 1 : gap, 0, moved!)
  return next
}

export interface NavigationOrder<S extends NavSection> {
  sections: ComputedRef<S[]>
  /** Move a section into the gap before `gap` (the section count is after the last) */
  moveSection: (from: number, gap: number) => void
  /** Move a page within its section, the same way */
  moveItem: (section: number, from: number, gap: number) => void
}

export function useNavigationOrder<S extends NavSection>(defaults: S[]): NavigationOrder<S> {
  load()

  const sections = computed(() => arrange(defaults, parse(saved.value)))

  const save = async (next: S[]) => {
    const previous = saved.value
    saved.value = serialize(next.map((s) => [s.id, s.items.map((item) => item.id)]))
    if (saved.value === previous) return
    try {
      await axios.put('/settings', { data: { navigation_order: saved.value } })
    } catch (err) {
      console.error('Failed to save the navigation order:', err)
      saved.value = previous
      showError(t('jukebox', 'Couldn’t save the navigation order'))
    }
  }

  return {
    sections,
    moveSection: (from, gap) => save(move(sections.value, from, gap)),
    moveItem: (section, from, gap) =>
      save(
        sections.value.map((s, i) =>
          i === section ? { ...s, items: move(s.items, from, gap) } : s,
        ),
      ),
  }
}
