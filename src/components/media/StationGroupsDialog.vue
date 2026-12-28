<template>
  <NcDialog
    :name="t('jukebox', 'Groups for {station}', { station: station.name }, { escape: false })"
    :buttons="buttons"
    size="normal"
    @closing="$emit('close')">
    <p class="hint">
      {{
        t(
          'jukebox',
          'Put the station in groups of your own to find it quickly. Type a name to make a new one.',
        )
      }}
    </p>
    <NcSelect
      v-model="chosen"
      :options="options"
      :input-label="t('jukebox', 'Groups')"
      :placeholder="t('jukebox', 'Morning, Jazz, Driving…')"
      multiple
      taggable
      :push-tags="true" />
  </NcDialog>
</template>

<script lang="ts">
  import { computed, defineComponent, ref, type PropType } from 'vue'
  import { t } from '@nextcloud/l10n'
  import { showError } from '@nextcloud/dialogs'
  import NcDialog from '@nextcloud/vue/components/NcDialog'
  import NcSelect from '@nextcloud/vue/components/NcSelect'
  import { axios } from '@/axios'
  import type { RadioStation } from '@/models/media'

  export default defineComponent({
    name: 'StationGroupsDialog',
    components: { NcDialog, NcSelect },
    props: {
      station: { type: Object as PropType<RadioStation>, required: true },
      /** Groups the listener already has, offered first */
      allGroups: { type: Array as PropType<string[]>, default: () => [] },
    },
    emits: {
      saved: (_groups: string[]) => true,
      close: () => true,
    },
    setup(props, { emit }) {
      const chosen = ref<string[]>([...(props.station.groups ?? [])])
      const options = computed(() =>
        [...new Set([...props.allGroups, ...chosen.value])].sort((a, b) => a.localeCompare(b)),
      )
      const saving = ref(false)

      const save = async (): Promise<boolean> => {
        saving.value = true
        try {
          const res = await axios.put(`/radio/stations/${props.station.remoteUuid}`, {
            station: { groups: chosen.value },
          })
          emit('saved', res.data.station?.groups ?? chosen.value)
          return true
        } catch (err) {
          console.error('Failed to save station groups:', err)
          showError(t('jukebox', 'Couldn’t save the groups'))
          return false
        } finally {
          saving.value = false
        }
      }

      const buttons = computed(() => [
        { label: t('jukebox', 'Cancel'), variant: 'secondary' as const },
        {
          label: t('jukebox', 'Save'),
          variant: 'primary' as const,
          disabled: saving.value,
          callback: save,
        },
      ])

      return { chosen, options, buttons, t }
    },
  })
</script>

<style scoped>
  .hint {
    color: var(--color-text-maxcontrast);
    margin-bottom: 0.75rem;
  }
</style>
