<template>
  <span class="media-cover" :style="{ '--media-cover-size': `${size}px` }">
    <img
      v-if="src && !failed"
      :src="src"
      alt=""
      loading="lazy"
      class="media-cover__image"
      :width="size"
      :height="size"
      @error="failed = true" />
    <component :is="icon" v-else :size="size" class="media-cover__fallback" />
    <PlayStateOverlay
      v-if="state || hoverPlay"
      :state="state"
      :hover-play="hoverPlay"
      :icon-size="Math.round(size * 0.65)" />
    <!-- With a picture, a small badge says what kind of thing it is; without, the icon does -->
    <span v-if="badge && src && !failed" class="media-cover__badge" :title="badgeLabel">
      <component :is="badge" :size="12" />
    </span>
  </span>
</template>

<script lang="ts">
  import { defineComponent, ref, watch, type Component, type PropType } from 'vue'
  import PlayStateOverlay from '@/components/media/PlayStateOverlay.vue'
  import type { PlayState } from '@/composables/useNowPlaying'

  /** An item's picture, falling back to its icon, with an optional badge for its kind */
  export default defineComponent({
    name: 'MediaCover',
    components: { PlayStateOverlay },
    props: {
      /** Set on the item playing now */
      state: { type: String as PropType<PlayState>, default: null },
      /** A play icon over the picture while its row is hovered, where a click plays it */
      hoverPlay: { type: Boolean, default: false },
      src: { type: String as PropType<string | null>, default: null },
      /** Drawn in place of a missing or broken picture */
      icon: { type: Object as PropType<Component>, required: true },
      /** The kind of item, shown in the picture's corner */
      badge: { type: Object as PropType<Component | null>, default: null },
      badgeLabel: { type: String, default: '' },
      size: { type: Number, default: 44 },
    },
    setup(props) {
      const failed = ref(false)
      watch(
        () => props.src,
        () => (failed.value = false),
      )
      return { failed }
    },
  })
</script>

<style scoped lang="scss">
  .media-cover {
    position: relative;
    display: inline-flex;
    flex-shrink: 0;
    width: var(--media-cover-size);
    height: var(--media-cover-size);
    border-radius: var(--border-radius);
  }

  .media-cover__image {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: var(--border-radius);
  }

  .media-cover__badge {
    position: absolute;
    // Above the playing and hover overlay
    z-index: 2;
    // The top corner: some lists draw a progress bar along the bottom
    inset-inline-end: -4px;
    top: -4px;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    background-color: var(--color-main-background);
    color: var(--color-main-text);
    box-shadow: 0 0 0 1px var(--color-border);
  }
</style>
