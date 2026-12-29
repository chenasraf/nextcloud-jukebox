<template>
  <span
    class="row-progress"
    role="progressbar"
    :aria-valuenow="Math.round(value * 100)"
    aria-valuemin="0"
    aria-valuemax="100"
    :aria-label="label">
    <span class="row-progress__fill" :style="{ width: `${value * 100}%` }" />
  </span>
</template>

<script lang="ts">
  import { defineComponent } from 'vue'

  /**
   * How far into an item you are, along the bottom of its whole row: the list
   * row it's placed in positions it
   */
  export default defineComponent({
    name: 'RowProgress',
    props: {
      /** From 0 to 1 */
      value: { type: Number, required: true },
      label: { type: String, required: true },
    },
  })
</script>

<style scoped lang="scss">
  .row-progress {
    position: absolute;
    // Clear of the row's rounded ends
    inset-inline: calc(var(--list-item-border-radius, var(--border-radius-element)) / 2);
    bottom: 1px;
    height: 3px;
    border-radius: 2px;
    background-color: var(--color-border-dark);
    overflow: hidden;
    pointer-events: none;
  }

  .row-progress__fill {
    display: block;
    height: 100%;
    background-color: var(--color-primary-element);
    transition: width 0.25s linear;
  }
</style>
