import { getLanguage } from '@nextcloud/l10n'

export function formatTime(seconds: number): string {
  const m = Math.floor(seconds / 60)
  const s = Math.floor(seconds % 60)
  return `${m.toString().padStart(2, '0')}:${s.toString().padStart(2, '0')}`
}

export function formatDuration(seconds: number): string {
  const h = Math.floor(seconds / 3600)
  const m = Math.floor(seconds / 60 - h * 60)
  const s = Math.floor(seconds % 60)
  let formatted = ''
  if (h > 0) {
    formatted += `${h}:${m.toString().padStart(2, '0')}:`
  } else {
    formatted += `${m}:`
  }
  formatted += s.toString().padStart(2, '0')
  return formatted
}

/** "5 minutes ago", "yesterday", in the user's language */
export function formatRelativeTime(unixSeconds: number, nowMs: number = Date.now()): string {
  const diff = unixSeconds - nowMs / 1000
  const units: [Intl.RelativeTimeFormatUnit, number][] = [
    ['year', 31_536_000],
    ['month', 2_592_000],
    ['week', 604_800],
    ['day', 86_400],
    ['hour', 3_600],
    ['minute', 60],
  ]
  const format = new Intl.RelativeTimeFormat(getLanguage(), { numeric: 'auto' })
  for (const [unit, seconds] of units) {
    if (Math.abs(diff) >= seconds) {
      return format.format(Math.round(diff / seconds), unit)
    }
  }
  return format.format(0, 'minute')
}

export const formatDate = (iso: string): string => {
  const date = new Date(iso)
  return date.toLocaleDateString(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  })
}
