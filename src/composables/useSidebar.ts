import { computed, ref, watch } from 'vue'
import playback from '@/composables/usePlayback'

export type SidebarTab = 'info' | 'queue' | 'lyrics'

/** Open state and tab are kept across reloads */
const STORAGE_KEY = 'jukebox.sidebar'

function load(): { open: boolean; tab: SidebarTab } {
  try {
    const saved = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? '{}')
    const tab: SidebarTab = ['info', 'queue', 'lyrics'].includes(saved.tab) ? saved.tab : 'info'
    return { open: saved.open === true, tab }
  } catch {
    return { open: false, tab: 'info' }
  }
}

const saved = load()
const open = ref(saved.open)
const tab = ref<SidebarTab>(saved.tab)

watch([open, tab], () => {
  localStorage.setItem(STORAGE_KEY, JSON.stringify({ open: open.value, tab: tab.value }))
})

/** Lyrics are for songs; podcasts, audiobooks and radio have none */
// A song from someone else's shared playlist has its lyrics in their files
const hasLyrics = computed(
  () => playback.currentMedia.value?.type === 'track' && !playback.currentMedia.value.shared,
)

// Moving on to something without lyrics leaves the Lyrics tab for the queue
watch(
  () => playback.currentMedia.value?.type,
  (type) => {
    if (type && type !== 'track' && tab.value === 'lyrics') tab.value = 'queue'
  },
)

/** The tab shown: Lyrics stays chosen while nothing is playing, but shows the queue */
const activeTab = computed<SidebarTab>(() =>
  tab.value === 'lyrics' && !hasLyrics.value ? 'queue' : tab.value,
)

/** Open the sidebar on a tab, or close it if that tab is already showing */
function toggle(target: SidebarTab) {
  if (open.value && activeTab.value === target) {
    open.value = false
  } else {
    tab.value = target
    open.value = true
  }
}

export function useSidebar() {
  return {
    open,
    tab,
    activeTab,
    hasLyrics,
    toggle,
    isShowing: (target: SidebarTab) => open.value && activeTab.value === target,
  }
}
