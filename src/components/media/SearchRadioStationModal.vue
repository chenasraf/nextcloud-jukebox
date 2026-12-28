<template>
  <NcModal close-on-click-outside @close="$emit('close')">
    <!-- The modal ignores Escape typed into its search field, so catch it as it bubbles -->
    <div class="modal" @keydown.esc="$emit('close')">
      <h4>Search Radio Stations</h4>

      <div class="modal-search-bar">
        <NcAppNavigationSearch v-model="searchTerm" placeholder="Search stations…" />
      </div>

      <div v-if="searchResults.length">
        <div class="radio-station-list">
          <RadioStationCardItem
            v-for="station in searchResults"
            :key="station.remoteUuid"
            :station="station"
            @add="onAddStation" />
        </div>
      </div>

      <LoadingPlaceholder v-else-if="searching" variant="card" :count="4" />

      <NcEmptyContent
        v-else-if="searchFailed"
        :name="t('jukebox', 'Couldn’t search stations')"
        :description="t('jukebox', 'Check your connection, or try again in a moment.')">
        <template #icon><AlertCircleOutline /></template>
        <template #action>
          <NcButton @click="performSearch">
            <template #icon><Refresh :size="20" /></template>
            {{ t('jukebox', 'Try again') }}
          </NcButton>
        </template>
      </NcEmptyContent>

      <NcEmptyContent
        v-else-if="searchTerm.trim()"
        :name="t('jukebox', 'No stations found')"
        :description="t('jukebox', 'Try a station name, a city or a genre.')">
        <template #icon><MagnifyRemoveOutline /></template>
      </NcEmptyContent>

      <NcEmptyContent
        v-else
        :name="t('jukebox', 'Search radio stations')"
        :description="t('jukebox', 'Search by station name, city or genre.')">
        <template #icon><Radio /></template>
      </NcEmptyContent>
    </div>
  </NcModal>
</template>

<script lang="ts">
  import { defineComponent, ref, watch } from 'vue'
  import { t } from '@nextcloud/l10n'
  import NcModal from '@nextcloud/vue/components/NcModal'
  import NcAppNavigationSearch from '@nextcloud/vue/components/NcAppNavigationSearch'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
  import LoadingPlaceholder from '@/components/LoadingPlaceholder.vue'
  import AlertCircleOutline from '@icons/AlertCircleOutline.vue'
  import MagnifyRemoveOutline from '@icons/MagnifyRemoveOutline.vue'
  import Radio from '@icons/Radio.vue'
  import Refresh from '@icons/Refresh.vue'
  import RadioStationCardItem from '@/components/media/RadioStationCardItem.vue'
  import { axios } from '@/axios'
  import type { RadioStation } from '@/models/media'

  export default defineComponent({
    name: 'SearchRadioStationModal',
    components: {
      NcModal,
      NcAppNavigationSearch,
      RadioStationCardItem,
      NcButton,
      NcEmptyContent,
      LoadingPlaceholder,
      AlertCircleOutline,
      MagnifyRemoveOutline,
      Radio,
      Refresh,
    },
    emits: ['close', 'add-station'],
    props: {
      stations: {
        type: Array as () => RadioStation[],
        default: () => [],
      },
    },
    setup(props, { emit }) {
      const searchTerm = ref('')
      const searchResults = ref<RadioStation[]>([])
      const searching = ref(false)
      const searchFailed = ref(false)

      // Typing fires overlapping searches; only the latest one may write results
      let latestSearch = 0

      const performSearch = async () => {
        const search = ++latestSearch
        searchFailed.value = false
        if (!searchTerm.value.trim()) {
          searchResults.value = []
          searching.value = false
          return
        }

        searching.value = true
        try {
          const res = await axios.get(`/radio/search/${encodeURIComponent(searchTerm.value)}`)
          if (search !== latestSearch) return
          searchResults.value = res.data.stations.filter((station: RadioStation) => {
            return !props.stations.some((s) => s.remoteUuid === station.remoteUuid)
          })
        } catch (err) {
          if (search !== latestSearch) return
          console.error('Search failed:', err)
          searchResults.value = []
          searchFailed.value = true
        } finally {
          if (search === latestSearch) searching.value = false
        }
      }

      const onAddStation = (station: RadioStation) => {
        emit('add-station', station)
        const index = searchResults.value.findIndex((s) => s.remoteUuid === station.remoteUuid)
        searchResults.value.splice(index, 1)
      }

      let debounceTimeout: number | undefined
      watch(searchTerm, () => {
        clearTimeout(debounceTimeout)
        debounceTimeout = window.setTimeout(performSearch, 400)
      })

      return {
        searching,
        searchFailed,
        searchTerm,
        searchResults,
        performSearch,
        onAddStation,
        t,
      }
    },
  })
</script>

<style scoped>
  .modal {
    padding: 1rem;
  }

  .modal h4 {
    margin-top: 0;
  }

  .modal-search-bar {
    margin-bottom: 1rem;
  }

  .radio-station-list {
    display: flex;
    flex-wrap: wrap;
  }
</style>
