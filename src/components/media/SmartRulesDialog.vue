<template>
  <NcDialog
    :name="editing ? t('jukebox', 'Edit smart playlist') : t('jukebox', 'New smart playlist')"
    :buttons="buttons"
    size="normal"
    @closing="$emit('close')">
    <div class="rules">
      <NcTextField v-if="!editing" v-model="name" :label="t('jukebox', 'Name')" />

      <fieldset class="type-choice" role="radiogroup" :aria-label="t('jukebox', 'What to include')">
        <NcCheckboxRadioSwitch
          v-for="option in typeOptions"
          :key="option.value"
          v-model="rules.type"
          :value="option.value"
          name="smart-type"
          type="radio"
          button-variant
          button-variant-grouped="horizontal">
          {{ option.label }}
        </NcCheckboxRadioSwitch>
      </fieldset>

      <NcTextField
        v-if="rules.type !== 'podcast'"
        v-model="genre"
        :label="t('jukebox', 'Genre contains')" />
      <NcTextField
        v-if="rules.type === 'track'"
        v-model="artist"
        :label="t('jukebox', 'Artist contains')" />
      <div v-if="rules.type !== 'podcast'" class="row">
        <NcTextField v-model="yearFrom" type="number" :label="t('jukebox', 'From year')" />
        <NcTextField v-model="yearTo" type="number" :label="t('jukebox', 'To year')" />
      </div>
      <NcSelect
        v-model="addedWithin"
        :options="addedOptions"
        :input-label="rules.type === 'podcast' ? t('jukebox', 'Published') : t('jukebox', 'Added')"
        :clearable="false" />
      <NcCheckboxRadioSwitch
        v-if="rules.type === 'podcast'"
        v-model="rules.unplayedOnly"
        type="switch">
        {{ t('jukebox', 'Only episodes I haven’t played') }}
      </NcCheckboxRadioSwitch>
      <div class="row">
        <NcSelect
          v-model="sort"
          :options="sortOptions"
          :input-label="t('jukebox', 'Order')"
          :clearable="false" />
        <NcSelect
          v-model="limit"
          :options="limitOptions"
          :input-label="t('jukebox', 'At most')"
          :clearable="false" />
      </div>
    </div>
  </NcDialog>
</template>

<script lang="ts">
  import { computed, defineComponent, reactive, ref, type PropType } from 'vue'
  import { n, t } from '@nextcloud/l10n'
  import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
  import NcDialog from '@nextcloud/vue/components/NcDialog'
  import NcSelect from '@nextcloud/vue/components/NcSelect'
  import NcTextField from '@nextcloud/vue/components/NcTextField'
  import type { SmartRules } from '@/models/media'

  interface Option<T> {
    value: T
    label: string
  }

  export default defineComponent({
    name: 'SmartRulesDialog',
    components: { NcCheckboxRadioSwitch, NcDialog, NcSelect, NcTextField },
    props: {
      /** The rules being edited; a new smart playlist when absent */
      initial: { type: Object as PropType<SmartRules | null>, default: null },
    },
    emits: {
      save: (_rules: SmartRules, _name: string) => true,
      close: () => true,
    },
    setup(props, { emit }) {
      const editing = props.initial !== null
      const start: SmartRules = props.initial ?? {
        type: 'track',
        genre: null,
        artist: null,
        yearFrom: null,
        yearTo: null,
        addedWithinDays: null,
        unplayedOnly: false,
        sort: 'newest',
        limit: 100,
      }
      const rules = reactive({ type: start.type, unplayedOnly: start.unplayedOnly })
      const name = ref('')
      const genre = ref(start.genre ?? '')
      const artist = ref(start.artist ?? '')
      const yearFrom = ref(start.yearFrom ? String(start.yearFrom) : '')
      const yearTo = ref(start.yearTo ? String(start.yearTo) : '')

      const typeOptions: Option<SmartRules['type']>[] = [
        { value: 'track', label: t('jukebox', 'Songs') },
        { value: 'podcast', label: t('jukebox', 'Podcast episodes') },
        { value: 'video', label: t('jukebox', 'Videos') },
      ]
      const addedOptions: Option<number | null>[] = [
        { value: null, label: t('jukebox', 'Any time') },
        ...[7, 30, 90, 365].map((days) => ({
          value: days,
          label: n('jukebox', 'In the last day', 'In the last %n days', days),
        })),
      ]
      const sortOptions: Option<SmartRules['sort']>[] = [
        { value: 'newest', label: t('jukebox', 'Newest first') },
        { value: 'title', label: t('jukebox', 'By title') },
        { value: 'random', label: t('jukebox', 'Shuffled') },
      ]
      const limitOptions: Option<number>[] = [25, 50, 100, 250, 500].map((value) => ({
        value,
        label: n('jukebox', '%n item', '%n items', value),
      }))
      const addedWithin = ref(
        addedOptions.find((o) => o.value === start.addedWithinDays) ?? addedOptions[0]!,
      )
      const sort = ref(sortOptions.find((o) => o.value === start.sort) ?? sortOptions[0]!)
      const limit = ref(limitOptions.find((o) => o.value === start.limit) ?? limitOptions[2]!)

      const valid = computed(() => editing || name.value.trim() !== '')
      const save = (): boolean => {
        if (!valid.value) return false
        emit(
          'save',
          {
            type: rules.type,
            genre: genre.value.trim() || null,
            artist: artist.value.trim() || null,
            yearFrom: Number(yearFrom.value) || null,
            yearTo: Number(yearTo.value) || null,
            addedWithinDays: addedWithin.value.value,
            unplayedOnly: rules.unplayedOnly,
            sort: sort.value.value,
            limit: limit.value.value,
          },
          name.value.trim(),
        )
        return true
      }
      const buttons = computed(() => [
        { label: t('jukebox', 'Cancel'), variant: 'secondary' as const },
        {
          label: editing ? t('jukebox', 'Save') : t('jukebox', 'Create'),
          variant: 'primary' as const,
          disabled: !valid.value,
          callback: save,
        },
      ])

      return {
        editing,
        rules,
        name,
        genre,
        artist,
        yearFrom,
        yearTo,
        addedWithin,
        sort,
        limit,
        typeOptions,
        addedOptions,
        sortOptions,
        limitOptions,
        buttons,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .rules {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    padding-bottom: 1rem;
  }

  // Nextcloud joins grouped buttons itself; a gap or stretching here breaks the group
  .type-choice {
    display: flex;
    border: none;
    padding: 0;
    margin: 0;
  }

  .row {
    display: flex;
    gap: 0.5rem;
    border: none;
    padding: 0;
    margin: 0;

    > * {
      flex: 1;
    }
  }
</style>
