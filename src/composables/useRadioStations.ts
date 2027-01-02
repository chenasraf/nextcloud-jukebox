import { computed, reactive, ref } from 'vue'
import { showError } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { axios } from '@/axios'
import playback from '@/composables/usePlayback'
import type { RadioStation } from '@/models/media'

/**
 * The listener's saved stations, shared by the Radio page and the player, so
 * saving a station from either place shows everywhere at once.
 */
const stations = ref<RadioStation[]>([])
const loaded = ref(false)
let loading: Promise<void> | null = null
/** Stations being saved, by radio-browser id, so a double click can't save twice */
const saving = reactive(new Set<string>())

/** Every page of a station list; the Radio page shows every saved station */
export async function allPages(url: string): Promise<RadioStation[]> {
  const limit = 200
  const all: RadioStation[] = []
  for (let offset = 0; ; offset += limit) {
    const res = await axios.get(url, { params: { offset, limit } })
    const page: RadioStation[] = res.data.stations
    all.push(...page)
    if (page.length < limit) return all
  }
}

/** Loads the saved stations afresh; a load already under way is shared */
function load(): Promise<void> {
  loading ??= allPages('/radio/stations')
    .then((list) => {
      stations.value = list
      loaded.value = true
    })
    .finally(() => (loading = null))
  return loading
}

/** Loads the saved stations once, for places that only need to know what's saved */
function ensureLoaded(): Promise<void> {
  return loaded.value ? Promise.resolve() : load()
}

const savedUuids = computed(() => new Set(stations.value.map((s) => s.remoteUuid)))

function isSaved(remoteUuid: unknown): boolean {
  return savedUuids.value.has(String(remoteUuid))
}

/** The saved copy of a station, when the listener has one */
function savedCopy(remoteUuid: string): RadioStation | undefined {
  return stations.value.find((s) => s.remoteUuid === remoteUuid)
}

async function save(station: RadioStation): Promise<RadioStation | null> {
  const uuid = station.remoteUuid
  const existing = savedCopy(uuid)
  if (existing) return existing
  if (saving.has(uuid)) return null
  saving.add(uuid)
  try {
    const res = await axios.post('/radio/stations', { station })
    const saved: RadioStation = res.data.station
    stations.value.unshift(saved)
    // The queue holds its own copies of the station: they're the saved one now
    for (const item of playback.queue.value) {
      if (item.type === 'radio' && item.remoteUuid === uuid) item.id = saved.id ?? uuid
    }
    return saved
  } catch (err) {
    console.error('Failed to save radio station:', err)
    showError(
      t(
        'jukebox',
        'Couldn’t save {name}',
        { name: station.name || t('jukebox', 'this station') },
        { escape: false },
      ),
    )
    return null
  } finally {
    saving.delete(uuid)
  }
}

/**
 * Saves a station by its stream link: the Radio Browser station with that
 * stream, or the listener's own. Resolves to the saved station, or null after
 * telling the listener why it couldn't be saved.
 */
async function saveStreamUrl(url: string): Promise<RadioStation | null> {
  try {
    const res = await axios.post('/radio/stations/from-url', { url })
    const saved: RadioStation = res.data.station
    if (!savedCopy(saved.remoteUuid)) stations.value.unshift(saved)
    return saved
  } catch (err) {
    console.error('Failed to save a stream:', err)
    const message = (err as { response?: { data?: { message?: string } } })?.response?.data?.message
    showError(
      message === 'The stream couldn’t be reached'
        ? t('jukebox', 'Couldn’t reach that stream. Check the link and try again.')
        : message === 'That’s a web page, not a stream'
          ? t(
              'jukebox',
              'That link leads to a web page, not a stream. Paste the station’s stream link instead.',
            )
          : t('jukebox', 'Couldn’t save that stream. Try again in a moment.'),
    )
    return null
  }
}

/** Drops a station the server has already removed */
function forget(remoteUuid: string) {
  const index = stations.value.findIndex((s) => s.remoteUuid === remoteUuid)
  if (index !== -1) stations.value.splice(index, 1)
}

export function useRadioStations() {
  return {
    stations,
    loaded,
    load,
    ensureLoaded,
    isSaved,
    savedCopy,
    save,
    saveStreamUrl,
    saving,
    forget,
  }
}
