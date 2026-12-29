export type MoveDirection = 'top' | 'up' | 'down' | 'bottom'

/**
 * The single moves, from one place to another, that shift a group of items
 * one step or to an end, keeping their order among themselves. Each move sees
 * the list as the moves before it left it.
 *
 * @param selected The places of the items to move
 * @param length How long the list is
 */
export function groupMoves(
  selected: number[],
  direction: MoveDirection,
  length: number,
): [from: number, to: number][] {
  const sorted = [...new Set(selected)].filter((i) => i >= 0 && i < length).sort((a, b) => a - b)
  const moves: [number, number][] = []
  switch (direction) {
    case 'top':
      sorted.forEach((from, k) => {
        if (from !== k) moves.push([from, k])
      })
      break
    case 'bottom':
      ;[...sorted].reverse().forEach((from, k) => {
        if (from !== length - 1 - k) moves.push([from, length - 1 - k])
      })
      break
    case 'up': {
      // An item already at the top, or behind one that can't move, stays put
      let floor = 0
      for (const from of sorted) {
        if (from > floor) moves.push([from, from - 1])
        else floor = from + 1
      }
      break
    }
    case 'down': {
      let ceiling = length - 1
      for (const from of [...sorted].reverse()) {
        if (from < ceiling) moves.push([from, from + 1])
        else ceiling = from - 1
      }
      break
    }
  }
  return moves
}

/** The list after the moves, without changing the one given */
export function applyMoves<T>(list: T[], moves: [number, number][]): T[] {
  const next = [...list]
  for (const [from, to] of moves) {
    const [item] = next.splice(from, 1)
    if (item !== undefined) next.splice(to, 0, item)
  }
  return next
}
