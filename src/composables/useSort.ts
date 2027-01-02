import { computed, reactive, type ComputedRef } from 'vue'
import { showError } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { axios } from '@/axios'
import type { SortOption } from '@/utils/sorting'

/** Every page's chosen order, by its setting's name, as saved in the user's settings */
const chosen = reactive<Record<string, string>>({})
let loaded: Promise<void> | null = null

/** Read the saved orders once per page load; every sorted page shares them */
function loadSorts(): Promise<void> {
  loaded ??= axios
    .get('/settings')
    .then((res) => {
      for (const [key, value] of Object.entries(res.data ?? {})) {
        // A choice made while the settings were loading wins
        if (key.startsWith('sort_') && typeof value === 'string' && !(key in chosen)) {
          chosen[key] = value
        }
      }
    })
    .catch((err) => {
      console.error('Failed to load the sort settings:', err)
      loaded = null
    })
  return loaded
}

export interface Sort<T> {
  options: SortOption<T>[]
  /** The chosen option's value */
  value: ComputedRef<string>
  set: (value: string) => Promise<void>
  /** A sorted copy of the list */
  apply: (list: readonly T[]) => T[]
}

/**
 * The order a page lists its items in, kept in the user's settings under
 * `setting`. The first option is the default, the same as on the server.
 */
export function useSort<T>(setting: string, options: SortOption<T>[]): Sort<T> {
  loadSorts()

  const option = computed(() => options.find((o) => o.value === chosen[setting]) ?? options[0]!)

  const set = async (value: string) => {
    if (value === option.value.value) return
    const had = setting in chosen
    const previous = chosen[setting]
    chosen[setting] = value
    try {
      await axios.put('/settings', { data: { [setting]: value } })
    } catch (err) {
      console.error('Failed to save the sort order:', err)
      if (had) chosen[setting] = previous!
      else delete chosen[setting]
      showError(t('jukebox', 'Couldn’t save the sort order'))
    }
  }

  return {
    options,
    value: computed(() => option.value.value),
    set,
    apply: (list) => [...list].sort(option.value.compare),
  }
}
