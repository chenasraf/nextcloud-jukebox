<template>
  <NcButton
    v-if="shown"
    :variant="variant"
    :size="size"
    :aria-label="t('jukebox', 'Save station')"
    :title="t('jukebox', 'Save {name} to your stations', { name: stationName }, { escape: false })"
    :disabled="busy"
    @click.stop="onSave">
    <template #icon>
      <NcLoadingIcon v-if="busy" :size="20" />
      <Plus v-else :size="20" />
    </template>
    <template v-if="withLabel">{{ t('jukebox', 'Save station') }}</template>
  </NcButton>
</template>

<script lang="ts">
  import { computed, defineComponent, onMounted, type PropType } from 'vue'
  import { t } from '@nextcloud/l10n'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import Plus from '@icons/Plus.vue'
  import { useRadioStations } from '@/composables/useRadioStations'
  import type { RadioStation } from '@/models/media'

  /** Saves a station the listener is trying out; shows nothing once it's saved */
  export default defineComponent({
    name: 'SaveStationButton',
    components: { NcButton, NcLoadingIcon, Plus },
    props: {
      station: {
        type: Object as PropType<RadioStation>,
        required: true,
      },
      withLabel: {
        type: Boolean,
        default: false,
      },
      variant: {
        type: String as PropType<'primary' | 'secondary' | 'tertiary'>,
        default: 'tertiary',
      },
      size: {
        type: String as PropType<'small' | 'normal'>,
        default: 'normal',
      },
    },
    emits: ['saved'],
    setup(props, { emit }) {
      const radio = useRadioStations()
      // Until the saved stations are known, a saved station would flash a Save button
      onMounted(() => void radio.ensureLoaded().catch(() => {}))
      const shown = computed(() => radio.loaded.value && !radio.isSaved(props.station.remoteUuid))
      const busy = computed(() => radio.saving.has(props.station.remoteUuid))
      const stationName = computed(() => props.station.name || t('jukebox', 'this station'))

      const onSave = async () => {
        const saved = await radio.save(props.station)
        if (saved) emit('saved', saved)
      }

      return { shown, busy, stationName, onSave, t }
    },
  })
</script>
