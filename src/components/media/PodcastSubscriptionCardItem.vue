<template>
  <div class="podcast-card" data-context-menu :style="{ width }" @click="onClick">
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
          :title="feedErrorText(subscription.last_fetch_error_reason)">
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
      </div>
    </div>

    <NcButton
      class="favorite-button"
      :class="{ 'favorite-button--on': subscription.favorited }"
      :aria-label="favoriteLabel"
      :title="favoriteLabel"
      :aria-pressed="subscription.favorited"
      @click.stop="toggleFavorite">
      <template #icon>
        <Star v-if="subscription.favorited" :size="20" />
        <StarOutline v-else :size="20" />
      </template>
    </NcButton>

    <NcActions class="card-actions" :aria-label="t('jukebox', 'More')" @click.stop>
      <NcActionButton close-after-click @click="toggleFavorite">
        <template #icon>
          <StarOutline v-if="subscription.favorited" :size="20" />
          <Star v-else :size="20" />
        </template>
        {{ favoriteLabel }}
      </NcActionButton>
      <NcActionCheckbox
        :model-value="subscription.notify_new_episodes"
        @update:model-value="setPodcastNotify(subscription, $event)">
        {{ t('jukebox', 'Notify about new episodes') }}
      </NcActionCheckbox>
      <NcActionButton close-after-click @click="$emit('edit-groups', subscription)">
        <template #icon><TagMultipleOutline :size="20" /></template>
        {{ t('jukebox', 'Groups…') }}
      </NcActionButton>
      <NcActionButton close-after-click @click="remove(subscription)">
        <template #icon><Delete :size="20" /></template>
        {{ t('jukebox', 'Unsubscribe') }}
      </NcActionButton>
    </NcActions>
  </div>
</template>

<script lang="ts">
  import { computed, defineComponent, type PropType } from 'vue'
  import { t } from '@nextcloud/l10n'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import NcActions from '@nextcloud/vue/components/NcActions'
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'
  import Star from '@icons/Star.vue'
  import StarOutline from '@icons/StarOutline.vue'
  import TagMultipleOutline from '@icons/TagMultipleOutline.vue'
  import { setPodcastFavorite, setPodcastNotify } from '@/composables/usePodcastFavorites'
  import NcActionCheckbox from '@nextcloud/vue/components/NcActionCheckbox'
  import AlertCircleOutline from '@icons/AlertCircleOutline.vue'
  import Podcast from '@icons/Podcast.vue'
  import Delete from '@icons/Delete.vue'
  import type { PodcastSubscription } from '@/models/media'
  import { htmlToText } from '@/utils/text'
  import { feedErrorText } from '@/utils/feedErrors'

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
    emits: ['click', 'remove', 'edit-groups'],
    components: {
      NcActions,
      NcActionButton,
      NcActionCheckbox,
      Star,
      StarOutline,
      TagMultipleOutline,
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

      const favoriteLabel = computed(() =>
        props.subscription.favorited
          ? t('jukebox', 'Remove from favorites')
          : t('jukebox', 'Add to favorites'),
      )
      const toggleFavorite = () =>
        setPodcastFavorite(props.subscription, !props.subscription.favorited)

      return {
        t,
        feedErrorText,
        onClick,
        remove,
        htmlToText,
        title,
        fetching,
        favoriteLabel,
        toggleFavorite,
        setPodcastNotify,
      }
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
    }

    // Over the cover's corners: the star stays when it's on, the rest shows on hover
    .favorite-button,
    .card-actions {
      position: absolute;
      top: 1.25rem;
      transition: opacity 0.15s;
      opacity: 0;
    }

    // Solid, so they read over any artwork
    .favorite-button,
    .card-actions :deep(.action-item__menutoggle) {
      background-color: var(--color-main-background) !important;
      box-shadow: 0 1px 4px rgb(0 0 0 / 30%);

      &:hover {
        background-color: var(--color-background-hover) !important;
      }
    }

    .favorite-button {
      inset-inline-start: 1.25rem;

      &--on {
        opacity: 1;
        color: var(--color-warning-text, var(--color-warning)) !important;
      }
    }

    .card-actions {
      inset-inline-end: 1.25rem;
    }

    &:hover,
    &:focus-within {
      .favorite-button,
      .card-actions {
        opacity: 1;
      }
    }

    // No hover on touch screens: the menu stays in sight, and stars from it
    @media (hover: none) {
      .card-actions {
        opacity: 1;
      }
    }
  }
</style>
