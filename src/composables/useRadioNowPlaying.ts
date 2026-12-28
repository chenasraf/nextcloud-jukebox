import { computed, ref, watch } from 'vue'
import { axios } from '@/axios'
import playback from '@/composables/usePlayback'

/** Stations change songs every few minutes; the server keeps each answer briefly too */
const POLL_MS = 20_000

const title = ref<string | null>(null)
let timer: number | undefined
let polledUuid: string | null = null

const playingStation = computed(() => {
  const media = playback.currentMedia.value
  return media?.type === 'radio' && playback.isPlaying.value ? String(media.remoteUuid) : null
})

async function poll(uuid: string) {
  try {
    const res = await axios.get(`/radio/${uuid}/now-playing`)
    if (polledUuid === uuid) title.value = res.data.title ?? null
  } catch {
    // Not knowing the song isn't worth an error; the station keeps playing
    if (polledUuid === uuid) title.value = null
  }
}

watch(
  playingStation,
  (uuid) => {
    window.clearInterval(timer)
    if (uuid !== polledUuid) title.value = null
    polledUuid = uuid
    if (!uuid) return
    poll(uuid)
    timer = window.setInterval(() => poll(uuid), POLL_MS)
  },
  { immediate: true },
)

/** What the playing station is playing, when it says; null otherwise */
export function useRadioNowPlaying() {
  return { title, station: playingStation }
}
