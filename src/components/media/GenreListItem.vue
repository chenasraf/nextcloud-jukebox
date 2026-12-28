<template>
  <NcListItem :name="genre.name" :bold="false" @click.prevent="onSelect">
    <template #icon>
      <img v-if="genre.cover" :src="genre.cover" alt="" class="cover" width="44" height="44" />
      <Tag v-else :size="44" />
    </template>

    <template #subname>
      {{ n('jukebox', '%n track', '%n tracks', genre.trackCount) }}
    </template>

    <template #actions>
      <NcActionButton @click.stop="onSelect">
        <template #icon>
          <ChevronRight :size="20" />
        </template>
        {{ t('jukebox', 'View') }}
      </NcActionButton>
    </template>
  </NcListItem>
</template>

<script lang="ts">
  import { defineComponent, type PropType } from 'vue'
  import { n, t } from '@nextcloud/l10n'

  import NcListItem from '@nextcloud/vue/components/NcListItem'
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'

  import Tag from '@icons/Tag.vue'
  import ChevronRight from '@icons/ChevronRight.vue'

  import type { Genre } from '@/models/media'

  export default defineComponent({
    name: 'GenreListItem',
    props: {
      genre: {
        type: Object as PropType<Genre>,
        required: true,
      },
    },
    components: {
      NcListItem,
      NcActionButton,
      Tag,
      ChevronRight,
    },
    emits: ['select'],
    setup(props, { emit }) {
      const onSelect = () => emit('select', props.genre)

      return { onSelect, n, t }
    },
  })
</script>

<style scoped lang="scss">
  .cover {
    border-radius: 4px;
    object-fit: cover;
  }
</style>
