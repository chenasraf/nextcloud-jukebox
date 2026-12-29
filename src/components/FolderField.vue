<template>
  <div class="folder-field">
    <NcTextField
      :model-value="modelValue"
      :label="label"
      :placeholder="placeholder"
      :disabled="disabled"
      @update:model-value="$emit('update:modelValue', String($event))"
      @change="commit(modelValue)"
      @keydown.enter.prevent="commit(modelValue)" />
    <NcButton :disabled="disabled" @click="pick">
      <template #icon><FolderOutline :size="20" /></template>
      {{ t('jukebox', 'Pick a folder') }}
    </NcButton>
  </div>
</template>

<script lang="ts">
  import { defineComponent } from 'vue'
  import { t } from '@nextcloud/l10n'
  import { getFilePickerBuilder } from '@nextcloud/dialogs'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcTextField from '@nextcloud/vue/components/NcTextField'
  import FolderOutline from '@icons/FolderOutline.vue'

  /** Paths are kept relative to the user's files */
  const clean = (path: string) => path.trim().replace(/^\/+/, '')

  /**
   * A folder in the user's files, typed or picked. `commit` fires with the
   * cleaned path when it's settled: on leaving the field, Enter, or a pick.
   */
  export default defineComponent({
    name: 'FolderField',
    components: { NcButton, NcTextField, FolderOutline },
    props: {
      modelValue: { type: String, required: true },
      label: { type: String, required: true },
      placeholder: { type: String, default: '' },
      disabled: { type: Boolean, default: false },
    },
    emits: {
      'update:modelValue': (_value: string) => true,
      commit: (_value: string) => true,
    },
    setup(props, { emit }) {
      let committed = clean(props.modelValue)
      const commit = (value: string) => {
        const path = clean(value)
        emit('update:modelValue', path)
        if (path === committed) return
        committed = path
        emit('commit', path)
      }

      const pick = async () => {
        try {
          const picker = getFilePickerBuilder(props.label)
            .allowDirectories(true)
            .addButton({
              label: t('jukebox', 'Select'),
              callback: (nodes) => {
                const node = nodes?.[0]
                if (node) commit(node.path)
              },
            })
            .build()
          await picker.pick()
        } catch (err) {
          if ((err as Error).message?.includes('No nodes selected')) return
          console.error('Failed to open folder picker:', err)
        }
      }

      return { commit, pick, t }
    },
  })
</script>

<style scoped lang="scss">
  .folder-field {
    display: flex;
    align-items: flex-end;
    gap: 0.5rem;

    :deep(.input-field) {
      flex: 1;
      min-width: 0;
    }

    // The field gives way, not the button's label
    :deep(.button-vue) {
      flex-shrink: 0;
    }
  }
</style>
