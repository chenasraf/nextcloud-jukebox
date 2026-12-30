import { onMounted, reactive } from 'vue'

export interface Loader {
  loading: boolean
  /** The load failed for a reason other than "not found" */
  failed: boolean
  /** The server answered 404: the thing asked for doesn't exist */
  notFound: boolean
  /** Run the load again, e.g. from a "Try again" button */
  reload: () => Promise<void>
  /** Run the load again behind what's on screen: no loading state, and a failure changes nothing */
  refresh: () => Promise<void>
}

interface LoaderOptions {
  /** Start on mount (default true) */
  immediate?: boolean
  /** What's being loaded, for the console */
  label?: string
  /**
   * True while the page already shows data, e.g. from a cache. The load then
   * runs in the background: no loading state, and a failure keeps what's on
   * screen instead of replacing it with an error.
   */
  quiet?: () => boolean
}

function statusOf(err: unknown): number | undefined {
  return (err as { response?: { status?: number } } | null)?.response?.status
}

/**
 * Run a view's data load and track how it went. `load` stores what it fetched
 * itself; the loader only records loading, failure and not-found.
 */
export function useLoader(
  load: () => Promise<unknown>,
  { immediate = true, label = 'data', quiet = () => false }: LoaderOptions = {},
): Loader {
  const state: Loader = reactive({
    loading: immediate && !quiet(),
    failed: false,
    notFound: false,
    reload: () => run(quiet()),
    refresh: () => run(true),
  })

  async function run(background: boolean): Promise<void> {
    if (!background) {
      state.loading = true
    }
    state.failed = false
    state.notFound = false
    try {
      await load()
    } catch (err) {
      console.error(`Failed to load ${label}:`, err)
      if (background) {
        return
      }
      if (statusOf(err) === 404) {
        state.notFound = true
      } else {
        state.failed = true
      }
    } finally {
      state.loading = false
    }
  }

  if (immediate) {
    onMounted(state.reload)
  }
  return state
}
