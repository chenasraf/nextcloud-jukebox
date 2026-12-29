<template>
  <div
    class="selectable"
    :class="[
      `selectable--${layout}`,
      { 'selectable--selected': selected, 'selectable--active': selection.active.value },
    ]"
    @click.capture="onClick"
    @pointerdown="onPointerDown"
    @pointerup="cancelPress"
    @pointerleave="cancelPress"
    @pointercancel="cancelPress">
    <button
      type="button"
      class="selectable__box"
      role="checkbox"
      :aria-checked="selected"
      :aria-label="selected ? t('jukebox', 'Deselect') : t('jukebox', 'Select')"
      :title="selected ? t('jukebox', 'Deselect') : t('jukebox', 'Select')"
      @click.stop.prevent="selection.toggle(itemKey, $event.shiftKey)">
      <CheckboxMarked v-if="selected" :size="20" />
      <CheckboxBlankOutline v-else :size="20" />
    </button>
    <slot />
  </div>
</template>

<script lang="ts">
  import { computed, defineComponent, onBeforeUnmount, type PropType } from 'vue'
  import { t } from '@nextcloud/l10n'
  import CheckboxMarked from '@icons/CheckboxMarked.vue'
  import CheckboxBlankOutline from '@icons/CheckboxBlankOutline.vue'
  import type { Selection } from '@/composables/useSelection'

  /** Held this long, a touch selects instead of opening or playing */
  const LONG_PRESS_MS = 500

  /**
   * Makes a row or card selectable: a checkbox over its picture, Ctrl/Cmd+click
   * to pick it, Shift+click for a range, and a long press on a touch screen.
   * While anything is selected, a plain click selects too.
   */
  export default defineComponent({
    name: 'SelectableItem',
    components: { CheckboxMarked, CheckboxBlankOutline },
    props: {
      selection: { type: Object as PropType<Selection<unknown>>, required: true },
      itemKey: { type: String, required: true },
      /** Where the checkbox sits: over a row's picture, or a card's corner */
      layout: { type: String as PropType<'row' | 'card'>, default: 'row' },
    },
    setup(props) {
      const selected = computed(() => props.selection.isSelected(props.itemKey))

      // The item's own controls keep working: its menu, buttons and links
      const isControl = (target: EventTarget | null) =>
        target instanceof Element &&
        !!target.closest('.action-item, .selectable__box, input, textarea, select')

      let suppressClick = false
      const onClick = (event: MouseEvent) => {
        if (suppressClick) {
          suppressClick = false
          event.preventDefault()
          event.stopPropagation()
          return
        }
        if (isControl(event.target)) return
        const picking = event.ctrlKey || event.metaKey || event.shiftKey
        if (!picking && !props.selection.active.value) return
        event.preventDefault()
        event.stopPropagation()
        props.selection.toggle(props.itemKey, event.shiftKey)
      }

      let pressTimer: number | undefined
      const cancelPress = () => window.clearTimeout(pressTimer)
      const onPointerDown = (event: PointerEvent) => {
        if (event.pointerType !== 'touch' || isControl(event.target)) return
        cancelPress()
        pressTimer = window.setTimeout(() => {
          suppressClick = true
          props.selection.toggle(props.itemKey)
          navigator.vibrate?.(10)
        }, LONG_PRESS_MS)
      }
      onBeforeUnmount(cancelPress)

      return { t, selected, onClick, onPointerDown, cancelPress }
    },
  })
</script>

<style scoped lang="scss">
  .selectable {
    position: relative;
    border-radius: var(--border-radius-element);

    &--selected {
      background-color: var(--color-primary-element-light);
    }
  }

  .selectable__box {
    all: unset;
    position: absolute;
    z-index: 2;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background-color: var(--color-main-background);
    color: var(--color-primary-element);
    box-shadow: 0 1px 4px rgb(0 0 0 / 30%);
    cursor: pointer;
    opacity: 0;
    transition: opacity 0.15s;

    &:focus-visible {
      opacity: 1;
      outline: 2px solid var(--color-primary-element);
    }
  }

  // On the top corner of a row's picture, small, leaving its middle to the play icon; a
  // page moves it where the picture sits further in
  .selectable--row .selectable__box {
    inset-inline-start: calc(var(--select-box-start, 2px) - 4px);
    top: 50%;
    width: 20px;
    height: 20px;
    margin-top: -26px;

    :deep(svg) {
      width: 16px;
      height: 16px;
    }
  }

  // In a card's top corner, clear of a star or menu at the other end; a page
  // can move it onto a picture that sits further in
  .selectable--card .selectable__box {
    inset-inline-start: var(--select-box-start, 0.375rem);
    top: var(--select-box-top, 0.375rem);
  }

  .selectable:hover .selectable__box,
  .selectable--active .selectable__box,
  .selectable--selected .selectable__box {
    opacity: 1;
  }

  // No hover on touch screens: a long press starts selecting
  @media (hover: none) {
    .selectable:not(.selectable--active) .selectable__box {
      display: none;
    }
  }
</style>
