<template>
  <span class="play-shuffle">
    <NcButton
      variant="tertiary"
      :disabled="!items.length"
      :aria-label="t('jukebox', 'Play all')"
      :title="t('jukebox', 'Play all')"
      @click="play">
      <template #icon><Play :size="20" /></template>
    </NcButton>
    <NcButton
      variant="tertiary"
      :disabled="!items.length"
      :aria-label="t('jukebox', 'Shuffle all')"
      :title="t('jukebox', 'Shuffle all')"
      @click="playback.playShuffled(items)">
      <template #icon><ShuffleVariant :size="20" /></template>
    </NcButton>
  </span>
</template>

<script lang="ts">
  import { defineComponent, type PropType } from 'vue'
  import { t } from '@nextcloud/l10n'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import Play from '@icons/Play.vue'
  import ShuffleVariant from '@icons/ShuffleVariant.vue'
  import playback, { type Playable } from '@/composables/usePlayback'

  /**
   * Play everything a page lists, or shuffle it: the queue is the page's list
   * either way, and Shuffle all turns shuffle on to pick the order
   */
  export default defineComponent({
    name: 'PlayShuffleButtons',
    components: { NcButton, Play, ShuffleVariant },
    props: {
      items: { type: Array as PropType<Playable[]>, required: true },
    },
    setup(props) {
      // Shuffle stays as it is, as with any Play; Shuffle all is what turns it on
      const play = () => {
        if (props.items.length) playback.overwriteQueue(props.items, 0)
      }
      return { t, play, playback }
    },
  })
</script>

<style scoped>
  .play-shuffle {
    display: inline-flex;
    align-items: center;
    gap: 0.125rem;
  }
</style>
