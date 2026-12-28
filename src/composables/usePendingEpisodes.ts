import { reactive } from 'vue'

/** Episodes waiting on a mark played/unplayed request, shared by every list and card */
const pending = reactive(new Set<number>())

export function usePendingEpisodes() {
  const isPending = (id: number) => pending.has(id)

  /** Shows the episodes as pending while the work runs, whatever its outcome */
  const whilePending = async <T>(ids: number[], work: () => Promise<T>): Promise<T> => {
    ids.forEach((id) => pending.add(id))
    try {
      return await work()
    } finally {
      ids.forEach((id) => pending.delete(id))
    }
  }

  return { isPending, whilePending }
}
