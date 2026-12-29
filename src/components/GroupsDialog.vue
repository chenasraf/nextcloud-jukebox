<template>
  <NcDialog :name="title" :buttons="buttons" size="normal" @closing="$emit('close')">
    <p class="hint">{{ hint }}</p>
    <NcSelect
      v-model="chosen"
      :options="options"
      :input-label="t('jukebox', 'Groups')"
      :placeholder="placeholder"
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

  /** Picks the listener's own groups for one thing they keep, such as a station or a podcast */
  export default defineComponent({
    name: 'GroupsDialog',
    components: { NcDialog, NcSelect },
    props: {
      title: { type: String, required: true },
      hint: { type: String, required: true },
      placeholder: { type: String, default: '' },
      /** The groups it's in now */
      groups: { type: Array as PropType<string[]>, default: () => [] },
      /** Groups the listener already has, offered first */
      allGroups: { type: Array as PropType<string[]>, default: () => [] },
      /** Stores the choice and gives back the groups as the server keeps them */
      save: {
        type: Function as PropType<(groups: string[]) => Promise<string[]>>,
        required: true,
      },
    },
    emits: {
      saved: (_groups: string[]) => true,
      close: () => true,
    },
    setup(props, { emit }) {
      const chosen = ref<string[]>([...props.groups])
      const options = computed(() =>
        [...new Set([...props.allGroups, ...chosen.value])].sort((a, b) => a.localeCompare(b)),
      )
      const saving = ref(false)

      const onSave = async (): Promise<boolean> => {
        saving.value = true
        try {
          emit('saved', await props.save(chosen.value))
          return true
        } catch (err) {
          console.error('Failed to save groups:', err)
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
          callback: onSave,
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
