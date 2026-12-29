<template>
  <div v-if="current" class="selection-bar" role="toolbar" :aria-label="t('jukebox', 'Selection')">
    <NcButton
      variant="tertiary"
      :aria-label="t('jukebox', 'Clear selection')"
      :title="t('jukebox', 'Clear selection (Esc)')"
      @click="current.selection.clear()">
      <template #icon><Close :size="20" /></template>
    </NcButton>
    <span class="selection-bar__count">
      {{ n('jukebox', '%n selected', '%n selected', current.selection.count.value) }}
    </span>
    <NcButton variant="tertiary" @click="current.selection.selectAll()">
      {{ t('jukebox', 'Select all') }}
    </NcButton>
    <div class="selection-bar__actions">
      <NcButton
        v-for="action in current.actions.value"
        :key="action.id"
        :variant="action.danger ? 'error' : 'secondary'"
        :disabled="busy"
        :title="action.label"
        @click="run(action)">
        <template #icon><component :is="action.icon" :size="20" /></template>
        <span class="selection-bar__label">{{ action.label }}</span>
      </NcButton>
    </div>
  </div>
</template>

<script lang="ts">
  import { computed, defineComponent, ref } from 'vue'
  import { n, t } from '@nextcloud/l10n'
  import { showError } from '@nextcloud/dialogs'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import Close from '@icons/Close.vue'
  import { activeSelection, type SelectionAction } from '@/composables/useSelection'

  /** What can be done with the items selected on the page, above the player */
  export default defineComponent({
    name: 'SelectionBar',
    components: { NcButton, Close },
    setup() {
      const current = computed(() => activeSelection.value)
      const busy = ref(false)

      const run = async (action: SelectionAction<unknown>) => {
        const selection = current.value?.selection
        if (!selection) return
        busy.value = true
        try {
          await action.run(selection.items.value)
          if (!action.keepSelection) selection.clear()
        } catch (err) {
          console.error(`Selection action ${action.id} failed:`, err)
          showError(t('jukebox', 'That didn’t work for all of the selected items'))
        } finally {
          busy.value = false
        }
      }

      return { current, busy, run, n, t }
    },
  })
</script>

<style scoped lang="scss">
  .selection-bar {
    flex-shrink: 0;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.25rem 0.5rem;
    padding: 0.375rem 0.5rem;
    border-top: 1px solid var(--color-border);
    background: var(--color-primary-element-light);
    // Narrows with the content area, not the window
    container: selection-bar / inline-size;
  }

  .selection-bar__count {
    font-weight: bold;
    white-space: nowrap;
  }

  .selection-bar__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem;
    margin-inline-start: auto;
  }

  // Narrow: the actions keep their icons and titles, and drop their labels
  @container selection-bar (max-width: 720px) {
    .selection-bar__label {
      display: none;
    }
  }
</style>
