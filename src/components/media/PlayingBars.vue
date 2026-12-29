<template>
  <span
    class="playing-bars"
    :class="{ 'playing-bars--paused': paused }"
    role="img"
    :aria-label="paused ? t('jukebox', 'Paused') : t('jukebox', 'Playing')"
    :title="paused ? t('jukebox', 'Paused') : t('jukebox', 'Playing')"
    :style="geometry">
    <span />
    <span />
    <span />
  </span>
</template>

<script lang="ts">
  import { computed, defineComponent } from 'vue'
  import { t } from '@nextcloud/l10n'

  /** Bouncing bars for the item playing; still while it's paused */
  export default defineComponent({
    name: 'PlayingBars',
    props: {
      paused: { type: Boolean, default: false },
      size: { type: Number, default: 16 },
    },
    setup(props) {
      // Whole pixels: fractions round differently per bar, and the bars come out uneven
      const geometry = computed(() => {
        const bar = Math.max(2, Math.round(props.size / 5))
        const gap = Math.max(1, Math.round(props.size / 8))
        return {
          '--bar': `${bar}px`,
          '--gap': `${gap}px`,
          width: `${bar * 3 + gap * 2}px`,
          height: `${Math.round(props.size)}px`,
        }
      })
      return { t, geometry }
    },
  })
</script>

<style scoped lang="scss">
  .playing-bars {
    display: inline-flex;
    align-items: flex-end;
    gap: var(--gap);
    flex-shrink: 0;

    span {
      flex: none;
      width: var(--bar);
      height: 100%;
      border-radius: 1px;
      background-color: currentColor;
      transform-origin: bottom;
      animation: playing-bars-bounce 0.9s ease-in-out infinite;

      &:nth-child(1) {
        animation-delay: -0.6s;
      }

      &:nth-child(2) {
        animation-delay: -0.2s;
      }

      &:nth-child(3) {
        animation-delay: -0.4s;
      }
    }
  }

  .playing-bars--paused span {
    animation-play-state: paused;
  }

  @keyframes playing-bars-bounce {
    0%,
    100% {
      transform: scaleY(0.3);
    }

    50% {
      transform: scaleY(1);
    }
  }

  // The bars are what says it's playing, so they still move, only slower
  @media (prefers-reduced-motion: reduce) {
    .playing-bars span {
      animation-duration: 1.8s;
    }
  }
</style>
