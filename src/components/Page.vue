<template>
  <div class="page">
    <PageTitle>
      <slot name="title" />
      <template v-if="$slots['title-actions']" #actions>
        <slot name="title-actions" />
      </template>
    </PageTitle>

    <main v-if="isLoading && placeholder" class="page-content">
      <LoadingPlaceholder v-if="placeholder === 'detail'" variant="header" />
      <LoadingPlaceholder :variant="placeholder === 'detail' ? 'row' : placeholder" />
    </main>

    <div v-else-if="isLoading" class="loader-wrapper">
      <NcLoadingIcon :size="64" />
    </div>

    <main v-else-if="isNotFound" class="page-content page-content--state">
      <NcEmptyContent
        :name="t('jukebox', 'Not found')"
        :description="t('jukebox', 'It may have been moved or deleted.')">
        <template #icon><FileQuestionOutline /></template>
        <template v-if="backTo" #action>
          <NcButton :to="backTo">
            <template #icon><ArrowLeft :size="20" /></template>
            {{ backLabel || t('jukebox', 'Go back') }}
          </NcButton>
        </template>
      </NcEmptyContent>
    </main>

    <main v-else-if="errorText" class="page-content page-content--state">
      <NcEmptyContent
        :name="errorText"
        :description="t('jukebox', 'Check your connection, or try again in a moment.')">
        <template #icon><AlertCircleOutline /></template>
        <template #action>
          <NcButton @click="retry">
            <template #icon><Refresh :size="20" /></template>
            {{ t('jukebox', 'Try again') }}
          </NcButton>
        </template>
      </NcEmptyContent>
    </main>

    <main v-else class="page-content">
      <slot />
    </main>
  </div>
</template>

<script lang="ts">
  import { computed, defineComponent, type PropType } from 'vue'
  import { t } from '@nextcloud/l10n'
  import PageTitle from '@/components/PageTitle.vue'
  import LoadingPlaceholder, { type PlaceholderVariant } from '@/components/LoadingPlaceholder.vue'
  import type { Loader } from '@/composables/useLoader'

  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import AlertCircleOutline from '@icons/AlertCircleOutline.vue'
  import ArrowLeft from '@icons/ArrowLeft.vue'
  import FileQuestionOutline from '@icons/FileQuestionOutline.vue'
  import Refresh from '@icons/Refresh.vue'

  export default defineComponent({
    name: 'Page',
    components: {
      PageTitle,
      LoadingPlaceholder,
      NcButton,
      NcEmptyContent,
      NcLoadingIcon,
      AlertCircleOutline,
      ArrowLeft,
      FileQuestionOutline,
      Refresh,
    },
    props: {
      /** The page's load: drives the spinner, "Not found" and the error */
      loader: {
        type: Object as PropType<Loader | null>,
        default: null,
      },
      /** Heading shown when the loader failed, e.g. "Couldn't load your albums" */
      errorMessage: {
        type: String,
        default: '',
      },
      loading: {
        type: Boolean,
        default: false,
      },
      /** A failure reported without a loader: shown as the heading, with "Try again" */
      error: {
        type: String,
        default: '',
      },
      notFound: {
        type: Boolean,
        default: false,
      },
      /** Where "Not found" links back to */
      backTo: {
        type: String,
        default: '',
      },
      backLabel: {
        type: String,
        default: '',
      },
      /**
       * The page's layout to show while it loads; `detail` is a cover-and-title
       * header over rows. Without one, the page shows a spinner.
       */
      placeholder: {
        type: String as PropType<PlaceholderVariant | 'detail' | ''>,
        default: '',
      },
    },
    emits: ['retry'],
    setup(props, { emit }) {
      const isLoading = computed(() => props.loading || Boolean(props.loader?.loading))
      const isNotFound = computed(() => props.notFound || Boolean(props.loader?.notFound))
      const errorText = computed(() => {
        if (props.error) {
          return props.error
        }
        if (props.loader?.failed) {
          return props.errorMessage || t('jukebox', 'Couldn’t load this page')
        }
        return ''
      })
      const retry = () => {
        props.loader?.reload()
        emit('retry')
      }
      return { isLoading, isNotFound, errorText, retry, t }
    },
  })
</script>

<style scoped lang="scss">
  .page {
    display: flex;
    flex-direction: column;
    height: 100%;
  }

  .page-content {
    flex: 1;
    overflow-y: auto;
    padding: 1rem;

    &--state {
      display: flex;
      align-items: center;
      justify-content: center;
    }
  }

  .loader-wrapper {
    display: flex;
    flex: 1;
    align-items: center;
    justify-content: center;
    padding: 2rem;
  }
</style>
