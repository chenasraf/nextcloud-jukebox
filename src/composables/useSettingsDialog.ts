import { nextTick, ref } from 'vue'

export type SettingsSection = 'music' | 'playback' | 'podcasts' | 'audiobooks' | 'videos'

/** Whether the settings dialog in App.vue is open */
const isOpen = ref(false)

/** Opens the settings dialog, scrolled to a section if one is named */
async function openSettings(section?: SettingsSection) {
  isOpen.value = true
  if (!section) return
  // The dialog draws its sections once open
  await nextTick()
  requestAnimationFrame(() =>
    document
      .getElementById(`settings-section_jukebox-settings-${section}`)
      ?.scrollIntoView({ block: 'start' }),
  )
}

export function useSettingsDialog() {
  return { isOpen, openSettings }
}
