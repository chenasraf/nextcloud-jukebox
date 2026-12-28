<template>
  <NcDialog
    v-if="helpOpen"
    :name="t('jukebox', 'Keyboard shortcuts')"
    size="small"
    @closing="helpOpen = false">
    <dl class="shortcuts">
      <template v-for="shortcut in shortcuts" :key="shortcut.action">
        <dt>
          <template v-for="(key, index) in shortcut.keys" :key="key">
            <span v-if="index > 0" class="or">{{ t('jukebox', 'or') }}</span>
            <kbd>{{ key }}</kbd>
          </template>
        </dt>
        <dd>{{ shortcut.action }}</dd>
      </template>
    </dl>
  </NcDialog>
</template>

<script lang="ts">
  import { defineComponent } from 'vue'
  import { t } from '@nextcloud/l10n'
  import NcDialog from '@nextcloud/vue/components/NcDialog'
  import { useShortcutsHelp } from '@/composables/useKeyboardShortcuts'

  export default defineComponent({
    name: 'KeyboardShortcutsDialog',
    components: { NcDialog },
    setup() {
      const { helpOpen } = useShortcutsHelp()
      const shortcuts = [
        { keys: [t('jukebox', 'Space'), 'K'], action: t('jukebox', 'Play or pause') },
        { keys: ['←', '→'], action: t('jukebox', 'Back or ahead 10 seconds') },
        { keys: ['Shift ←', 'Shift →'], action: t('jukebox', 'Previous or next') },
        { keys: ['+', '−'], action: t('jukebox', 'Faster or slower (podcasts and audiobooks)') },
        { keys: ['M'], action: t('jukebox', 'Mute or unmute') },
        { keys: ['I'], action: t('jukebox', 'Show or hide details') },
        { keys: ['Q'], action: t('jukebox', 'Show or hide the queue') },
        { keys: ['L'], action: t('jukebox', 'Show or hide lyrics') },
        { keys: ['?'], action: t('jukebox', 'Show these shortcuts') },
      ]
      return { helpOpen, shortcuts, t }
    },
  })
</script>

<style scoped lang="scss">
  .shortcuts {
    display: grid;
    grid-template-columns: max-content 1fr;
    gap: 0.5rem 1.5rem;
    margin: 0 0 1rem;

    dt {
      display: flex;
      align-items: center;
      gap: 0.35rem;
    }

    dd {
      margin: 0;
    }
  }

  kbd {
    display: inline-block;
    min-width: 1.6em;
    padding: 0.1em 0.45em;
    border: 1px solid var(--color-border-dark);
    border-bottom-width: 2px;
    border-radius: var(--border-radius-small);
    background: var(--color-background-dark);
    font-family: inherit;
    font-size: 0.9em;
    text-align: center;
  }

  .or {
    color: var(--color-text-maxcontrast);
    font-size: 0.85em;
  }
</style>
