export type Compare<T> = (a: T, b: T) => number

/** One way to order a list, as the sort menu offers it */
export interface SortOption<T> {
  value: string
  label: string
  compare: Compare<T>
}

// "Track 2" before "Track 10", and case and accents don't split names apart
const collator = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' })

/** A to Z by the text; items without any go last */
export const byText =
  <T>(get: (item: T) => string | null | undefined): Compare<T> =>
  (a, b) => {
    const x = get(a) || ''
    const y = get(b) || ''
    if (!x || !y) return (x ? 0 : 1) - (y ? 0 : 1)
    return collator.compare(x, y)
  }

/** Smallest first, or largest with `descending`; items without a number go last either way */
export const byNumber =
  <T>(get: (item: T) => number | null | undefined, descending = false): Compare<T> =>
  (a, b) => {
    const x = get(a)
    const y = get(b)
    if (x == null || y == null) return (x == null ? 1 : 0) - (y == null ? 1 : 0)
    return descending ? y - x : x - y
  }

/** The first comparison that tells the two apart */
export const thenBy =
  <T>(...compares: Compare<T>[]): Compare<T> =>
  (a, b) => {
    for (const compare of compares) {
      const result = compare(a, b)
      if (result !== 0) return result
    }
    return 0
  }
