<template>
  <span v-if="state" class="play-state play-state--current">
    <!-- Bars read as large as the play icon at a smaller size -->
    <PlayingBars :paused="state === 'paused'" :size="Math.round(iconSize * 0.7)" />
  </span>
  <span v-else-if="hoverPlay" class="play-state play-state--hover" aria-hidden="true">
    <Play :size="iconSize" />
  </span>
</template>

<script lang="ts">
  import { defineComponent, type PropType } from 'vue'
  import Play from '@icons/Play.vue'
  import PlayingBars from '@/components/media/PlayingBars.vue'
  import type { PlayState } from '@/composables/useNowPlaying'

  /**
   * Over a picture: the item playing is dimmed with bars, and another item
   * under the pointer is dimmed with a play icon, since a click plays it
   */
  export default defineComponent({
    name: 'PlayStateOverlay',
    components: { Play, PlayingBars },
    props: {
      state: { type: String as PropType<PlayState>, default: null },
      /** Off where the item has a play button of its own */
      hoverPlay: { type: Boolean, default: true },
      iconSize: { type: Number, default: 20 },
    },
  })
</script>

<style scoped lang="scss">
  .play-state {
    position: absolute;
    inset: 0;
    // Over the picture, and under whatever the picture's container puts after it
    z-index: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: inherit;
    background-color: rgb(0 0 0 / 55%);
    color: #fff;
    pointer-events: none;
  }

  .play-state--hover {
    opacity: 0;
    transition: opacity 0.12s;
  }
</style>

<!-- Unscoped: these rules start at the row or card around the picture -->
<style lang="scss">
  .list-item:hover .play-state--hover,
  [data-context-menu]:hover .play-state--hover {
    opacity: 1;
  }

  // While selecting, a click selects instead of playing
  .selectable--active .play-state--hover {
    display: none;
  }
</style>
