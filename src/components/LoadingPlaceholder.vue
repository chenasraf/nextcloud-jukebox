<template>
  <div
    :class="['placeholders', `placeholders--${variant}`]"
    role="status"
    aria-busy="true"
    :aria-label="t('jukebox', 'Loading…')">
    <template v-if="variant === 'header'">
      <div class="header">
        <div class="block cover" />
        <div class="lines">
          <div class="block line line--title" />
          <div class="block line" />
          <div class="block line line--short" />
        </div>
      </div>
    </template>

    <template v-else-if="variant === 'album'">
      <div v-for="i in count" :key="i" class="album">
        <div class="block album-cover" />
        <div class="album-tracks">
          <div v-for="j in 5" :key="j" class="block line" />
        </div>
      </div>
    </template>

    <template v-else>
      <div v-for="i in count" :key="i" class="item">
        <div class="block media" />
        <div class="lines">
          <div class="block line line--title" />
          <div class="block line line--short" />
        </div>
      </div>
    </template>
  </div>
</template>

<script lang="ts">
  import { defineComponent, type PropType } from 'vue'
  import { t } from '@nextcloud/l10n'

  export type PlaceholderVariant = 'row' | 'card' | 'tile' | 'video' | 'album' | 'header'

  /**
   * Grey shapes in the layout of a listing that is still loading, so the page
   * keeps its structure instead of showing a lone spinner.
   */
  export default defineComponent({
    name: 'LoadingPlaceholder',
    props: {
      variant: { type: String as PropType<PlaceholderVariant>, default: 'row' },
      count: { type: Number, default: 6 },
    },
    setup() {
      return { t }
    },
  })
</script>

<style scoped lang="scss">
  .block {
    background-color: var(--color-background-dark);
    border-radius: var(--border-radius-element, 8px);
    animation: pulse 1.6s ease-in-out infinite;
  }

  @keyframes pulse {
    50% {
      opacity: 0.5;
    }
  }

  @media (prefers-reduced-motion: reduce) {
    .block {
      animation: none;
    }
  }

  .lines {
    display: flex;
    flex: 1;
    flex-direction: column;
    gap: 0.5rem;
    min-width: 0;
  }

  .line {
    height: 0.75rem;
    width: 70%;

    &--title {
      height: 1rem;
      width: 50%;
    }

    &--short {
      width: 30%;
    }
  }

  // List rows, as NcListItem lays them out
  .placeholders--row {
    display: flex;
    flex-direction: column;

    .item {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      padding: 0.5rem 0.75rem;
    }

    .media {
      width: 44px;
      height: 44px;
      flex-shrink: 0;
    }
  }

  // Fixed-width cards with a square cover: podcasts, radio stations
  .placeholders--card {
    display: flex;
    flex-wrap: wrap;

    .item {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 0.75rem;
      width: 256px;
      padding: 0.75rem;
    }

    .media {
      width: 128px;
      height: 128px;
    }

    .lines {
      align-items: center;
      width: 100%;
    }
  }

  // Square tiles in a grid: audiobooks
  .placeholders--tile {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
    gap: 1.25rem;
    padding: 0.5rem 0;

    .item {
      display: flex;
      flex-direction: column;
      gap: 0.5rem;
      padding: 0.5rem;
    }

    .media {
      width: 100%;
      aspect-ratio: 1;
    }
  }

  // Video thumbnails
  .placeholders--video {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
    gap: 1rem;

    .item {
      display: flex;
      flex-direction: column;
      gap: 0.5rem;
    }

    .media {
      width: 100%;
      aspect-ratio: 16 / 9;
    }
  }

  // An album's cover card beside its track list
  .placeholders--album {
    display: flex;
    flex-direction: column;
    gap: 1.5rem;

    .album {
      display: flex;
      gap: 1.5rem;
    }

    .album-cover {
      width: 256px;
      height: 256px;
      flex-shrink: 0;
    }

    .album-tracks {
      display: flex;
      flex: 1;
      flex-direction: column;
      gap: 1rem;
      padding-top: 0.5rem;
    }
  }

  // A detail page's cover and title block
  .placeholders--header {
    .header {
      display: flex;
      gap: 1.5rem;
      margin-bottom: 1.5rem;
    }

    .cover {
      width: 180px;
      height: 180px;
      flex-shrink: 0;
    }

    .lines {
      padding-top: 0.5rem;
    }
  }
</style>
