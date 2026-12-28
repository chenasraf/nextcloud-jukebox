import { onMounted, reactive } from 'vue'

export interface Loader {
  loading: boolean
  /** The load failed for a reason other than "not found" */
  failed: boolean
  /** The server answered 404: the thing asked for doesn't exist */
  notFound: boolean
  /** Run the load again, e.g. from a "Try again" button */
  reload: () => Promise<void>
}

function statusOf(err: unknown): number | undefined {
  return (err as { response?: { status?: number } } | null)?.response?.status
}

/**
 * Run a view's data load and track how it went. `load` stores what it fetched
 * itself; the loader only records loading, failure and not-found.
 *
 * Starts on mount unless `immediate` is false.
 */
export function useLoader(
  load: () => Promise<unknown>,
  { immediate = true, label = 'data' }: { immediate?: boolean; label?: string } = {},
): Loader {
  const state: Loader = reactive({
    loading: immediate,
    failed: false,
    notFound: false,
    reload: async () => {
      state.loading = true
      state.failed = false
      state.notFound = false
      try {
        await load()
      } catch (err) {
        if (statusOf(err) === 404) {
          state.notFound = true
        } else {
          state.failed = true
          console.error(`Failed to load ${label}:`, err)
        }
      } finally {
        state.loading = false
      }
    },
  })

  if (immediate) {
    onMounted(state.reload)
  }
  return state
}
