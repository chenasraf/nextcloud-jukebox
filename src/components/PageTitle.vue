<template>
  <header class="page-title">
    <NcButton
      v-if="parent"
      class="back-button"
      variant="tertiary"
      :aria-label="t('jukebox', 'Back')"
      :title="t('jukebox', 'Back')"
      @click="goBack">
      <template #icon><ArrowLeft :size="20" /></template>
    </NcButton>
    <h3>
      <slot />
    </h3>
    <div v-if="$slots.actions" class="title-actions">
      <slot name="actions" />
    </div>
  </header>
</template>

<script lang="ts">
  import { computed, defineComponent } from 'vue'
  import { useRoute, useRouter } from 'vue-router'
  import { t } from '@nextcloud/l10n'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import ArrowLeft from '@icons/ArrowLeft.vue'

  export default defineComponent({
    name: 'PageTitle',
    components: { NcButton, ArrowLeft },
    setup() {
      const route = useRoute()
      const router = useRouter()
      const parent = computed(() => route.meta.parent ?? null)

      // vue-router records the previous in-app entry; a direct link or a new tab has none
      const goBack = () => {
        if (router.options.history.state.back) {
          router.back()
        } else if (parent.value) {
          router.push(parent.value)
        }
      }

      return { parent, goBack, t }
    },
  })
</script>

<style scoped lang="scss">
  // As tall as the sidebar toggle in the content's top corner plus its gap above
  // and below, so the toggle, back button and title share one centre line
  .page-title {
    position: sticky;
    top: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    box-sizing: border-box;
    min-height: calc(var(--default-clickable-area, 34px) + 2 * var(--app-navigation-padding, 8px));
    padding-block: var(--app-navigation-padding, 8px);
    background: var(--color-main-background);
    z-index: 10;
    border-bottom: 1px solid var(--color-border);

    h3 {
      flex: 1;
      text-align: center;
      margin: 0;
      line-height: var(--default-clickable-area, 34px);
      // Clear of the back button on both sides, so the title stays centred
      padding-inline: calc(2 * var(--default-clickable-area, 34px) + 1rem);
    }
  }

  // The page's own controls, at the far end so the title stays centred
  .title-actions {
    position: absolute;
    inset-inline-end: var(--app-navigation-padding, 8px);
    top: 50%;
    transform: translateY(-50%);
    display: flex;
    align-items: center;
    gap: 0.25rem;
  }

  // Beside the sidebar toggle Nextcloud puts in the content's top corner, not under it.
  // Centred by margins: NcButton sets its own transform while pressed, which
  // would replace a centring translate and drop the button down.
  .back-button {
    position: absolute;
    inset-inline-start: calc(var(--default-clickable-area, 34px) + 0.75rem);
    inset-block: 0;
    height: var(--default-clickable-area, 34px);
    margin-block: auto;
  }
</style>
