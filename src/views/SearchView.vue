<template>
  <Page placeholder="row" :loader="loader" :error-message="errorMessage">
    <template #title>{{ t('jukebox', 'Search') }}</template>

    <div class="search-filters" role="group" :aria-label="t('jukebox', 'Show')">
      <NcCheckboxRadioSwitch
        v-for="filter in filters"
        :key="filter.value"
        :model-value="kind"
        :value="filter.value"
        name="search-kind"
        type="radio"
        button-variant
        button-variant-grouped="horizontal"
        @update:model-value="setKind(filter.value)">
        {{ filter.label }}
      </NcCheckboxRadioSwitch>
    </div>

    <NcEmptyContent
      v-if="query.length < 2"
      :name="t('jukebox', 'Search your library')"
      :description="t('jukebox', 'Type at least two characters in the search field.')">
      <template #icon><Magnify /></template>
    </NcEmptyContent>

    <NcEmptyContent
      v-else-if="!results.length"
      :name="t('jukebox', 'Nothing found')"
      :description="
        t('jukebox', 'Nothing in your library matches “{query}”.', { query }, { escape: false })
      ">
      <template #icon><MagnifyRemoveOutline /></template>
    </NcEmptyContent>

    <section v-for="group in groups" v-else :key="group.type" class="search-group">
      <h3>{{ group.label }}</h3>
      <ul>
        <template v-for="result in group.results" :key="result.type + result.id">
          <!-- Songs, episodes and videos can go in a playlist together -->
          <SelectableItem
            v-if="PLAYLIST_TYPES[result.type]"
            :selection="selection"
            :item-key="result.type + ':' + result.id">
            <NcListItem :name="result.title" :bold="false" :to="result.path">
              <template #icon><component :is="group.icon" :size="24" /></template>
              <template v-if="result.subtitle" #subname>{{ result.subtitle }}</template>
            </NcListItem>
          </SelectableItem>
          <NcListItem v-else :name="result.title" :bold="false" :to="result.path">
            <template #icon><component :is="group.icon" :size="24" /></template>
            <template v-if="result.subtitle" #subname>{{ result.subtitle }}</template>
          </NcListItem>
        </template>
      </ul>
    </section>
  </Page>
</template>

<script lang="ts">
  import { computed, defineComponent, markRaw, ref, watch, type Component } from 'vue'
  import { useRoute } from 'vue-router'
  import { t } from '@nextcloud/l10n'
  import { axios } from '@/axios'
  import { useLoader } from '@/composables/useLoader'
  import Page from '@/components/Page.vue'
  import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
  import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
  import NcListItem from '@nextcloud/vue/components/NcListItem'
  import AccountMusic from '@icons/AccountMusic.vue'
  import Album from '@icons/Album.vue'
  import BookOpenVariant from '@icons/BookOpenVariant.vue'
  import Filmstrip from '@icons/Filmstrip.vue'
  import Magnify from '@icons/Magnify.vue'
  import MagnifyRemoveOutline from '@icons/MagnifyRemoveOutline.vue'
  import Music from '@icons/Music.vue'
  import Podcast from '@icons/Podcast.vue'
  import PlayCircleOutline from '@icons/PlayCircleOutline.vue'
  import RadioTower from '@icons/RadioTower.vue'

  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection } from '@/composables/useSelection'
  import { playlistAction } from '@/utils/selectionActions'

  interface SearchResult {
    type: string
    id: string
    title: string
    subtitle: string | null
    path: string
  }

  type Kind = 'all' | 'music' | 'podcasts' | 'audiobooks' | 'videos' | 'radio'

  /** The playlist item each kind of result goes in as; the others can't be selected */
  const PLAYLIST_TYPES: Record<string, 'track' | 'podcast' | 'video' | undefined> = {
    track: 'track',
    episode: 'podcast',
    video: 'video',
  }

  /** Which result types each filter shows */
  const KIND_TYPES: Record<Kind, string> = {
    all: '',
    music: 'track,album,artist',
    podcasts: 'podcast,episode',
    audiobooks: 'audiobook',
    videos: 'video',
    radio: 'radio',
  }

  export default defineComponent({
    name: 'SearchView',
    components: {
      SelectableItem,
      Page,
      NcCheckboxRadioSwitch,
      NcEmptyContent,
      NcListItem,
      Magnify,
      MagnifyRemoveOutline,
    },
    setup() {
      const route = useRoute()
      const query = computed(() => (typeof route.query.q === 'string' ? route.query.q.trim() : ''))
      const kind = ref<Kind>('all')
      const results = ref<SearchResult[]>([])

      const loader = useLoader(
        async () => {
          if (query.value.length < 2) {
            results.value = []
            return
          }
          const res = await axios.get('/search', {
            params: {
              q: query.value,
              types: KIND_TYPES[kind.value],
              limit: kind.value === 'all' ? 8 : 30,
            },
          })
          results.value = res.data.results
        },
        // Typing refines what's on screen; placeholders only before the first results
        { label: 'search results', quiet: () => results.value.length > 0 },
      )
      watch(query, () => loader.reload())
      const setKind = (value: Kind) => {
        kind.value = value
        loader.reload()
      }

      const groupInfo: Record<string, { label: string; icon: Component }> = {
        track: { label: t('jukebox', 'Tracks'), icon: markRaw(Music) },
        album: { label: t('jukebox', 'Albums'), icon: markRaw(Album) },
        artist: { label: t('jukebox', 'Artists'), icon: markRaw(AccountMusic) },
        podcast: { label: t('jukebox', 'Podcasts'), icon: markRaw(Podcast) },
        episode: { label: t('jukebox', 'Podcast episodes'), icon: markRaw(PlayCircleOutline) },
        audiobook: { label: t('jukebox', 'Audiobooks'), icon: markRaw(BookOpenVariant) },
        video: { label: t('jukebox', 'Videos'), icon: markRaw(Filmstrip) },
        radio: { label: t('jukebox', 'Radio stations'), icon: markRaw(RadioTower) },
      }
      const groups = computed(() => {
        const byType = new Map<string, SearchResult[]>()
        for (const result of results.value) {
          byType.set(result.type, [...(byType.get(result.type) ?? []), result])
        }
        return [...byType].map(([type, items]) => ({
          type,
          label: groupInfo[type]?.label ?? type,
          icon: groupInfo[type]?.icon ?? markRaw(Magnify),
          results: items,
        }))
      })

      const filters: { value: Kind; label: string }[] = [
        { value: 'all', label: t('jukebox', 'All') },
        { value: 'music', label: t('jukebox', 'Music') },
        { value: 'podcasts', label: t('jukebox', 'Podcasts') },
        { value: 'audiobooks', label: t('jukebox', 'Audiobooks') },
        { value: 'videos', label: t('jukebox', 'Videos') },
        { value: 'radio', label: t('jukebox', 'Radio') },
      ]

      const selection = useSelection(
        () => results.value.filter((r) => PLAYLIST_TYPES[r.type]),
        (r) => r.type + ':' + r.id,
      )
      registerSelection(
        selection,
        computed(() => [
          playlistAction((r: SearchResult) => {
            const type = PLAYLIST_TYPES[r.type]
            return type ? { type, id: Number(r.id) } : null
          }),
        ]),
      )

      return {
        selection,
        PLAYLIST_TYPES,
        query,
        kind,
        results,
        groups,
        filters,
        loader,
        setKind,
        errorMessage: t('jukebox', 'Couldn’t search your library'),
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .search-filters {
    display: flex;
    flex-wrap: wrap;
    margin-bottom: 1rem;
  }

  .search-group {
    margin-bottom: 1.5rem;

    ul {
      padding: 0;
      margin: 0;
    }
  }
</style>
