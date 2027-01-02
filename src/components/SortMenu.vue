<template>
  <NcActions :aria-label="t('jukebox', 'Sort')" :title="t('jukebox', 'Sort')">
    <template #icon><SortVariant :size="20" /></template>
    <NcActionCaption :name="t('jukebox', 'Sort by')" />
    <NcActionRadio
      v-for="option in sort.options"
      :key="option.value"
      :name="name"
      :value="option.value"
      :model-value="sort.value.value"
      @update:model-value="sort.set(option.value)">
      {{ option.label }}
    </NcActionRadio>
  </NcActions>
</template>

<script lang="ts">
  import { defineComponent, useId, type PropType } from 'vue'
  import { t } from '@nextcloud/l10n'
  import NcActions from '@nextcloud/vue/components/NcActions'
  import NcActionCaption from '@nextcloud/vue/components/NcActionCaption'
  import NcActionRadio from '@nextcloud/vue/components/NcActionRadio'
  import SortVariant from '@icons/SortVariant.vue'
  import type { Sort } from '@/composables/useSort'

  export default defineComponent({
    name: 'SortMenu',
    components: { NcActions, NcActionCaption, NcActionRadio, SortVariant },
    props: {
      // eslint-disable-next-line @typescript-eslint/no-explicit-any
      sort: { type: Object as PropType<Sort<any>>, required: true },
    },
    setup() {
      return { name: `sort-${useId()}`, t }
    },
  })
</script>
