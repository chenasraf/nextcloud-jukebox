<template>
  <div class="podcast-card" :style="{ width }" @click="onClick">
    <img
      v-if="subscription.image"
      :src="subscription.image"
      alt="Cover"
      width="128"
      height="128"
      class="cover" />
    <div v-else class="cover cover--empty">
      <Podcast :size="64" />
    </div>

    <div class="metadata-container">
      <div class="metadata">
        <div class="title">{{ title }}</div>
        <div
          v-if="subscription.last_fetch_error"
          class="status status--error"
          :title="subscription.last_fetch_error">
          <AlertCircleOutline :size="16" />
          {{ t('jukebox', 'Couldn’t read this feed') }}
        </div>
        <div v-else-if="fetching" class="status">
          <NcLoadingIcon :size="16" />
          {{ t('jukebox', 'Fetching…') }}
        </div>
        <div class="author" v-if="subscription.author">{{ subscription.author }}</div>
        <div class="description" v-if="subscription.description">
          {{ htmlToText(subscription.description) }}
        </div>
        <!-- Optional: show feed URL -->
        <!-- <div class="url" v-if="subscription.url">{{ subscription.url }}</div> -->
      </div>

      <NcButton class="remove-button" @click.stop="remove(subscription)">
        <template #icon>
          <Delete :size="20" />
        </template>
      </NcButton>
    </div>
  </div>
</template>

<script lang="ts">
  import { computed, defineComponent, type PropType } from 'vue'
  import { t } from '@nextcloud/l10n'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import AlertCircleOutline from '@icons/AlertCircleOutline.vue'
  import Podcast from '@icons/Podcast.vue'
  import Delete from '@icons/Delete.vue'
  import type { PodcastSubscription } from '@/models/media'
  import { htmlToText } from '@/utils/text'

  export default defineComponent({
    name: 'PodcastSubCardItem',
    props: {
      subscription: {
        type: Object as PropType<PodcastSubscription>,
        required: true,
      },
      width: {
        type: String,
        default: '256px',
      },
    },
    emits: ['click', 'remove'],
    components: {
      NcLoadingIcon,
      AlertCircleOutline,
      Podcast,
      Delete,
      NcButton,
    },
    setup(props, { emit }) {
      const onClick = () => emit('click')
      const remove = (sub: PodcastSubscription) => emit('remove', sub)

      // Before its feed is read, a podcast is known only by its address
      const title = computed(() => {
        const sub = props.subscription
        if (sub.title) return sub.title
        try {
          return new URL(sub.url ?? '').host.replace(/^www\./, '')
        } catch {
          return t('jukebox', 'Untitled podcast')
        }
      })
      // Its feed hasn't been read yet: it was just added
      const fetching = computed(
        () => props.subscription.last_fetched_at === null && !props.subscription.title,
      )

      return { t, onClick, remove, htmlToText, title, fetching }
    },
  })
</script>

<style scoped lang="scss">
  .podcast-card {
    padding: 0.75rem;
    border-radius: var(--border-radius-element);
    display: flex;
    flex-direction: column;
    align-items: start;
    transition: background 0.15s;
    position: relative;

    &,
    & * {
      cursor: pointer;
    }

    &:hover {
      background-color: var(--color-background-hover);
    }

    // Fills the card, so the grid's cards line up whatever their width
    .cover {
      width: 100%;
      height: auto;
      aspect-ratio: 1;
      border-radius: 8px;
      object-fit: cover;

      &--empty {
        display: flex;
        align-items: center;
        justify-content: center;
        background-color: var(--color-background-dark);
        color: var(--color-text-maxcontrast);
      }
    }

    .status {
      display: flex;
      align-items: center;
      gap: 0.25rem;
      font-size: 0.85rem;
      color: var(--color-text-maxcontrast);

      &--error {
        color: var(--color-text-error, var(--color-error-text));
      }
    }

    .metadata-container {
      display: flex;
      width: 100%;
      min-width: 0;
      gap: 0.5rem;
    }

    .metadata {
      margin-top: 0.5rem;
      flex: 1;
      overflow: hidden;

      .title {
        font-weight: bold;
        font-size: 1.1rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
      }

      .author {
        font-size: 0.95rem;
        color: var(--color-text-maxcontrast);
      }

      .description {
        font-size: 0.85rem;
        color: var(--color-text-maxcontrast);
        margin-top: 0.25rem;
        display: -webkit-box;
        -webkit-box-orient: vertical;
        -webkit-line-clamp: 2;
        line-clamp: 2;
        overflow: hidden;
        // Without line-clamp support, cap at two lines of whatever line-height the theme sets
        max-height: 2lh;
      }

      .url {
        font-size: 0.75rem;
        word-break: break-word;
        color: var(--color-text-lighter);
        margin-top: 0.25rem;
      }
    }

    .remove-button {
      position: absolute;
      top: 0.5rem;
      right: 0.5rem;
      transition: opacity 0.3s ease-in-out;
      opacity: 0;
    }

    &:hover .remove-button {
      opacity: 1;
    }
  }
</style>
