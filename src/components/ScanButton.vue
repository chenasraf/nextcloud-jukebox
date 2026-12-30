<template>
  <NcButton
    variant="tertiary"
    :disabled="scanning"
    :aria-label="label"
    :title="label"
    @click="start">
    <template #icon>
      <NcLoadingIcon v-if="scanning" :size="20" />
      <FolderSyncOutline v-else :size="20" />
    </template>
  </NcButton>
</template>

<script lang="ts">
  import { computed, defineComponent, onBeforeUnmount, onMounted, ref, type PropType } from 'vue'
  import { t } from '@nextcloud/l10n'
  import { axios } from '@/axios'
  import type { Loader } from '@/composables/useLoader'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import FolderSyncOutline from '@icons/FolderSyncOutline.vue'

  type LibraryKind = 'music' | 'videos' | 'audiobooks'

  /** How often the page asks for what the scan has found so far */
  const REFRESH_EVERY_MS = 3000

  /**
   * Scans a library for new files, refreshing the page's list while the scan
   * runs so what it finds shows up as it comes in.
   */
  export default defineComponent({
    name: 'ScanButton',
    components: { NcButton, NcLoadingIcon, FolderSyncOutline },
    props: {
      kind: { type: String as PropType<LibraryKind>, required: true },
      /** The page's load, run again for each refresh */
      loader: { type: Object as PropType<Loader>, required: true },
    },
    setup(props) {
      const scanning = ref(false)
      // The scan request stays open until the scan ends, unless a proxy cuts it short
      let requestOpen = false
      let timer: ReturnType<typeof setTimeout> | undefined
      let unmounted = false

      const isRunning = async (): Promise<boolean> => {
        try {
          const res = await axios.get(`/library/${props.kind}/scan`)
          return Boolean(res.data.running)
        } catch {
          return false
        }
      }

      const follow = () => {
        scanning.value = true
        clearTimeout(timer)
        timer = setTimeout(async () => {
          const running = await isRunning()
          await props.loader.refresh()
          if (unmounted) {
            return
          }
          if (running || requestOpen) {
            follow()
          } else {
            scanning.value = false
          }
        }, REFRESH_EVERY_MS)
      }

      const start = () => {
        if (scanning.value) {
          return
        }
        requestOpen = true
        axios
          .post(`/library/${props.kind}/scan`)
          // A cut-off request says nothing about the scan: the status does
          .catch(() => undefined)
          .finally(() => {
            requestOpen = false
          })
        follow()
      }

      // A scan may already be under way: the hourly one, or one started before a reload
      onMounted(async () => {
        if (await isRunning()) {
          follow()
        }
      })
      onBeforeUnmount(() => {
        unmounted = true
        clearTimeout(timer)
      })

      const label = computed(() =>
        scanning.value
          ? t('jukebox', 'Scanning for new files…')
          : t('jukebox', 'Scan for new files'),
      )

      return { scanning, label, start }
    },
  })
</script>
