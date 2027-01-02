<template>
  <Page placeholder="card" :loader="stationsLoader" :error-message="errorMessage">
    <template #title> Radio Stations </template>
    <template v-if="!searching && (favorites.length || stations.length)" #title-actions>
      <SortMenu :sort="sort" />
    </template>

    <div class="station-search" @keydown.esc="clearSearch">
      <NcTextField
        ref="searchField"
        v-model="searchTerm"
        :label="t('jukebox', 'Search stations')"
        :placeholder="t('jukebox', 'Station name, city, genre or stream link')"
        trailing-button-icon="close"
        :show-trailing-button="searching"
        @trailing-button-click="clearSearch">
        <template #icon><Magnify :size="20" /></template>
      </NcTextField>
    </div>

    <!-- A station the listener is trying out, so coming back here shows what's on and how to keep it -->
    <section v-if="tryingStation">
      <h4>{{ t('jukebox', 'Now playing') }}</h4>
      <div class="radio-station-list">
        <RadioStationCardItem
          :station="tryingStation"
          disable-play
          @click="playback.togglePlay"
          @play-next="playNext(tryingStation)"
          @add-to-queue="addToQueue(tryingStation)" />
      </div>
    </section>

    <NcNoteCard v-if="searchIsUrl" type="info" class="stream-link">
      <p>{{ t('jukebox', 'Save this stream as a station, then play it like any other.') }}</p>
      <NcButton variant="primary" :disabled="savingStream" @click="saveStream">
        <template #icon>
          <NcLoadingIcon v-if="savingStream" :size="20" />
          <Plus v-else :size="20" />
        </template>
        {{ t('jukebox', 'Save stream') }}
      </NcButton>
    </NcNoteCard>

    <section v-else-if="searching">
      <h4>{{ activeGenre ? activeGenre.label : t('jukebox', 'Stations') }}</h4>

      <LoadingPlaceholder v-if="searchLoading" variant="card" :count="4" />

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
        v-else-if="!shownResults.length"
        :name="t('jukebox', 'No stations found')"
        :description="t('jukebox', 'Try a station name, a city or a genre.')">
        <template #icon><MagnifyRemoveOutline /></template>
      </NcEmptyContent>

      <div v-else class="radio-station-list">
        <RadioStationCardItem
          v-for="station in shownResults"
          :key="station.remoteUuid"
          :station="station"
          @click="playStation(station)"
          @favorite="setFavorite(station, true)"
          @unfavorite="setFavorite(station, false)"
          @remove="removeStation(station)"
          @play-next="playNext(station)"
          @add-to-queue="addToQueue(station)"
          @edit-groups="editingGroups = station" />
      </div>
    </section>

    <template v-else>
      <!-- Something to play for someone who doesn't know a station's name -->
      <NcNoteCard v-if="browseFailed" type="warning" class="section-error">
        <p>{{ t('jukebox', 'Couldn’t load popular stations.') }}</p>
        <NcButton @click="loadBrowse">
          <template #icon><Refresh :size="20" /></template>
          {{ t('jukebox', 'Try again') }}
        </NcButton>
      </NcNoteCard>
      <LoadingPlaceholder v-else-if="browseLoading" variant="card" :count="4" />
      <template v-else>
        <section v-for="row in browseRows" :key="row.key">
          <h4>{{ row.title }}</h4>
          <div class="station-row">
            <RadioStationCardItem
              v-for="station in row.stations"
              :key="station.remoteUuid"
              :station="station"
              @click="playStation(station)"
              @favorite="setFavorite(station, true)"
              @unfavorite="setFavorite(station, false)"
              @remove="removeStation(station)"
              @play-next="playNext(station)"
              @add-to-queue="addToQueue(station)"
              @edit-groups="editingGroups = station" />
          </div>
        </section>
      </template>

      <section>
        <h4>{{ t('jukebox', 'Genres') }}</h4>
        <div class="genres">
          <NcButton
            v-for="genre in genres"
            :key="genre.tag"
            variant="secondary"
            size="small"
            @click="browseGenre(genre)">
            {{ genre.label }}
          </NcButton>
        </div>
      </section>

      <NcNoteCard v-if="favoritesLoader.failed" type="error" class="section-error">
        <p>{{ t('jukebox', 'Couldn’t load your favorite stations.') }}</p>
        <NcButton @click="favoritesLoader.reload">
          <template #icon><Refresh :size="20" /></template>
          {{ t('jukebox', 'Try again') }}
        </NcButton>
      </NcNoteCard>

      <div v-else-if="favorites.length">
        <h4>Favorites</h4>
        <div class="radio-station-list">
          <SelectableItem
            v-for="station in sortedFavorites"
            :key="station.remoteUuid"
            :selection="selection"
            :item-key="station.remoteUuid"
            layout="card">
            <RadioStationCardItem
              :station="station"
              @click="playStation(station)"
              @unfavorite="setFavorite(station, false)"
              @remove="removeStation(station)"
              @play-next="playNext(station)"
              @add-to-queue="addToQueue(station)"
              @edit-groups="editingGroups = station" />
          </SelectableItem>
        </div>
      </div>

      <div v-if="stations.length">
        <h4>My Stations</h4>
        <div
          v-if="allGroups.length"
          class="group-filter"
          role="group"
          :aria-label="t('jukebox', 'Show stations in')">
          <NcCheckboxRadioSwitch
            v-for="option in groupOptions"
            :key="option.value"
            :model-value="groupFilter"
            :value="option.value"
            name="station-group"
            type="radio"
            button-variant
            button-variant-grouped="horizontal"
            @update:model-value="groupFilter = option.value">
            {{ option.label }}
          </NcCheckboxRadioSwitch>
        </div>
        <div class="radio-station-list">
          <SelectableItem
            v-for="station in shownStations"
            :key="station.remoteUuid"
            :selection="selection"
            :item-key="station.remoteUuid"
            layout="card">
            <RadioStationCardItem
              :station="station"
              @click="playStation(station)"
              @favorite="setFavorite(station, true)"
              @unfavorite="setFavorite(station, false)"
              @remove="removeStation(station)"
              @play-next="playNext(station)"
              @add-to-queue="addToQueue(station)"
              @edit-groups="editingGroups = station" />
          </SelectableItem>
        </div>
      </div>

      <NcEmptyContent
        v-if="!favorites.length && !stations.length && !favoritesLoader.loading"
        :name="t('jukebox', 'No stations yet')"
        :description="
          t(
            'jukebox',
            'Search for radio stations from around the world, listen to any of them, and save the ones you like.',
          )
        ">
        <template #icon><Radio /></template>
        <template #action>
          <NcButton variant="primary" @click="focusSearch">
            <template #icon><Magnify :size="20" /></template>
            {{ t('jukebox', 'Search stations') }}
          </NcButton>
        </template>
      </NcEmptyContent>
    </template>

    <GroupsDialog
      v-if="editingGroups"
      :title="
        t('jukebox', 'Groups for {station}', { station: editingGroups.name }, { escape: false })
      "
      :hint="
        t(
          'jukebox',
          'Put the station in groups of your own to find it quickly. Type a name to make a new one.',
        )
      "
      :placeholder="t('jukebox', 'Morning, Jazz, Driving…')"
      :groups="editingGroups.groups ?? []"
      :all-groups="allGroups"
      :save="storeGroups"
      @saved="saveGroups"
      @close="editingGroups = null" />
  </Page>
</template>

<script lang="ts">
  import { computed, defineComponent, markRaw, ref, watch } from 'vue'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection, type SelectionAction } from '@/composables/useSelection'
  import { forEachItem, playlistAction, queueActions } from '@/utils/selectionActions'
  import StarIcon from '@icons/Star.vue'
  import StarOutlineIcon from '@icons/StarOutline.vue'
  import DeleteIcon from '@icons/Delete.vue'
  import { t } from '@nextcloud/l10n'
  import { axios } from '@/axios'
  import { showSuccess } from '@nextcloud/dialogs'
  import { useLoader } from '@/composables/useLoader'
  import { allPages, useRadioStations } from '@/composables/useRadioStations'
  import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
  import NcTextField from '@nextcloud/vue/components/NcTextField'
  import GroupsDialog from '@/components/GroupsDialog.vue'
  import LoadingPlaceholder from '@/components/LoadingPlaceholder.vue'
  import Page from '@/components/Page.vue'
  import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
  import AlertCircleOutline from '@icons/AlertCircleOutline.vue'
  import MagnifyRemoveOutline from '@icons/MagnifyRemoveOutline.vue'
  import Radio from '@icons/Radio.vue'
  import Magnify from '@icons/Magnify.vue'
  import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
  import Refresh from '@icons/Refresh.vue'
  import RadioStationCardItem from '@/components/media/RadioStationCardItem.vue'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import Plus from '@icons/Plus.vue'
  import type { RadioStation } from '@/models/media'
  import playback, { radioStationToPlayable, toPlayable } from '@/composables/usePlayback'
  import SortMenu from '@/components/SortMenu.vue'
  import { useSort } from '@/composables/useSort'
  import { byText, thenBy } from '@/utils/sorting'

  const byName = byText((station: RadioStation) => station.name)

  export default defineComponent({
    name: 'RadioStationsView',
    components: {
      SelectableItem,
      SortMenu,
      NcCheckboxRadioSwitch,
      NcTextField,
      GroupsDialog,
      LoadingPlaceholder,
      NcEmptyContent,
      AlertCircleOutline,
      MagnifyRemoveOutline,
      Radio,
      Magnify,
      Page,
      NcButton,
      RadioStationCardItem,
      NcNoteCard,
      NcLoadingIcon,
      Plus,
      Refresh,
    },
    setup() {
      const radio = useRadioStations()
      const stations = radio.stations
      const favorites = ref<RadioStation[]>([])

      const playStation = (station: RadioStation) => {
        playback.playMedia(toPlayable(station))
      }

      const addToQueue = (station: RadioStation) => {
        playback.addToQueue(toPlayable(station))
      }

      const playNext = (station: RadioStation) => {
        playback.addAsNext(toPlayable(station))
      }

      const errorMessage = t('jukebox', 'Couldn’t load your radio stations')
      const stationsLoader = useLoader(() => radio.load(), { label: 'stations' })
      // Loaded on its own so a failure here leaves the station list usable
      const favoritesLoader = useLoader(
        async () => {
          favorites.value = await allPages('/radio/favorites')
        },
        { label: 'favorite stations' },
      )

      // The station playing, while the listener hasn't saved it
      const tryingStation = computed<RadioStation | null>(() => {
        const media = playback.currentMedia.value
        if (media?.type !== 'radio' || !radio.loaded.value || radio.isSaved(media.remoteUuid)) {
          return null
        }
        return media as unknown as RadioStation
      })

      // Popular stations, near the listener (by their locale's country) and worldwide
      const nearby = ref<RadioStation[]>([])
      const worldwide = ref<RadioStation[]>([])
      const browseLoading = ref(false)
      const browseFailed = ref(false)
      const loadBrowse = async () => {
        browseLoading.value = true
        browseFailed.value = false
        try {
          const res = await axios.get('/radio/browse/popular')
          nearby.value = res.data.nearby
          worldwide.value = res.data.worldwide
        } catch (err) {
          console.error('Failed to load popular stations:', err)
          browseFailed.value = true
        } finally {
          browseLoading.value = false
        }
      }
      loadBrowse()
      const asSaved = (list: RadioStation[]) =>
        list.map((station) => radio.savedCopy(station.remoteUuid) ?? station)
      const browseRows = computed(() =>
        [
          {
            key: 'nearby',
            title: t('jukebox', 'Popular near you'),
            stations: asSaved(nearby.value),
          },
          {
            key: 'worldwide',
            title: t('jukebox', 'Popular stations'),
            stations: asSaved(worldwide.value),
          },
        ].filter((row) => row.stations.length),
      )

      // Radio Browser's tags, which are lowercase English whatever the language
      interface Genre {
        tag: string
        label: string
      }
      const genres: Genre[] = [
        { tag: 'pop', label: t('jukebox', 'Pop') },
        { tag: 'rock', label: t('jukebox', 'Rock') },
        { tag: 'jazz', label: t('jukebox', 'Jazz') },
        { tag: 'classical', label: t('jukebox', 'Classical') },
        { tag: 'news', label: t('jukebox', 'News') },
        { tag: 'talk', label: t('jukebox', 'Talk') },
        { tag: 'electronic', label: t('jukebox', 'Electronic') },
        { tag: 'hip hop', label: t('jukebox', 'Hip hop') },
        { tag: 'country', label: t('jukebox', 'Country') },
        { tag: 'oldies', label: t('jukebox', 'Oldies') },
        { tag: 'ambient', label: t('jukebox', 'Ambient') },
        { tag: 'chillout', label: t('jukebox', 'Chillout') },
      ]
      const activeGenre = ref<Genre | null>(null)

      // Searching radio-browser; results take the place of the saved stations
      const searchField = ref<InstanceType<typeof NcTextField> | null>(null)
      const searchTerm = ref('')
      const searchResults = ref<RadioStation[]>([])
      const searchLoading = ref(false)
      const searchFailed = ref(false)
      const searching = computed(() => searchTerm.value.trim() !== '' || activeGenre.value !== null)
      // A result the listener saved shows as their saved copy, with its star and groups
      const shownResults = computed(() => asSaved(searchResults.value))

      // Typing fires overlapping searches; only the latest one may write results
      let latestSearch = 0
      const performSearch = async () => {
        const search = ++latestSearch
        searchFailed.value = false
        const term = searchTerm.value.trim()
        const genre = activeGenre.value
        if (!term && !genre) {
          searchResults.value = []
          searchLoading.value = false
          return
        }
        searchLoading.value = true
        try {
          const res = await axios.get(
            genre
              ? `/radio/browse/tags/${encodeURIComponent(genre.tag)}`
              : `/radio/search/${encodeURIComponent(term)}`,
          )
          if (search !== latestSearch) return
          searchResults.value = res.data.stations
        } catch (err) {
          if (search !== latestSearch) return
          console.error('Search failed:', err)
          searchResults.value = []
          searchFailed.value = true
        } finally {
          if (search === latestSearch) searchLoading.value = false
        }
      }
      // A pasted stream link is saved as a station rather than searched for
      const searchIsUrl = computed(() => /^https?:\/\/\S+$/i.test(searchTerm.value.trim()))
      const savingStream = ref(false)
      const saveStream = async () => {
        savingStream.value = true
        try {
          const saved = await radio.saveStreamUrl(searchTerm.value.trim())
          if (saved) {
            showSuccess(t('jukebox', 'Saved {name}', { name: saved.name }, { escape: false }))
            clearSearch()
          }
        } finally {
          savingStream.value = false
        }
      }

      let debounceTimeout: number | undefined
      watch(searchTerm, (term) => {
        window.clearTimeout(debounceTimeout)
        if (searchIsUrl.value) {
          searchLoading.value = false
          return
        }
        // Typing a name replaces the genre being browsed; emptying the field
        // for a genre leaves its search alone
        if (term.trim()) activeGenre.value = null
        else if (activeGenre.value) return
        // Shows straight away, rather than the last search's results, while the new one waits
        if (term.trim()) searchLoading.value = true
        debounceTimeout = window.setTimeout(performSearch, 400)
      })
      const focusSearch = () => searchField.value?.focus()
      const browseGenre = (genre: Genre) => {
        activeGenre.value = genre
        searchTerm.value = ''
        performSearch()
      }
      const clearSearch = () => {
        activeGenre.value = null
        searchTerm.value = ''
      }

      // The favorites row and the station list each hold their own copy of a
      // station: the star changes on both
      const setFavorite = async (station: RadioStation, favorited: boolean) => {
        station.favorited = favorited
        for (const copy of stations.value) {
          if (copy.remoteUuid === station.remoteUuid) copy.favorited = favorited
        }
        if (favorited) {
          favorites.value.unshift(station)
        } else {
          const index = favorites.value.findIndex((s) => s.remoteUuid === station.remoteUuid)
          if (index !== -1) {
            favorites.value.splice(index, 1)
          }
        }
      }

      // The listener's own groups, and which one the list is narrowed to ('' for all)
      const groupFilter = ref('')
      const allGroups = computed(() =>
        [...new Set(stations.value.flatMap((s) => s.groups ?? []))].sort((a, b) =>
          a.localeCompare(b),
        ),
      )
      const groupOptions = computed(() => [
        { value: '', label: t('jukebox', 'All') },
        ...allGroups.value.map((group) => ({ value: group, label: group })),
      ])
      const sort = useSort<RadioStation>('sort_stations', [
        { value: 'name', label: t('jukebox', 'Name'), compare: byName },
        {
          value: 'country',
          label: t('jukebox', 'Country'),
          compare: thenBy(
            byText((station) => station.country),
            byName,
          ),
        },
      ])
      const sortedStations = computed(() => sort.apply(stations.value))
      const sortedFavorites = computed(() => sort.apply(favorites.value))
      const shownStations = computed(() =>
        groupFilter.value === ''
          ? sortedStations.value
          : sortedStations.value.filter((s) => (s.groups ?? []).includes(groupFilter.value)),
      )
      const editingGroups = ref<RadioStation | null>(null)
      const storeGroups = async (groups: string[]): Promise<string[]> => {
        const res = await axios.put(`/radio/stations/${editingGroups.value?.remoteUuid}`, {
          station: { groups },
        })
        return res.data.station?.groups ?? groups
      }
      const saveGroups = (groups: string[]) => {
        const edited = editingGroups.value
        if (!edited) return
        for (const list of [stations.value, favorites.value]) {
          const match = list.find((s) => s.remoteUuid === edited.remoteUuid)
          if (match) match.groups = groups
        }
        // A group that's now empty can't stay selected
        if (groupFilter.value && !allGroups.value.includes(groupFilter.value))
          groupFilter.value = ''
      }

      const removeStation = (station: RadioStation) => {
        radio.forget(station.remoteUuid)
        if (station.favorited) {
          setFavorite(station, false)
        }
      }

      // The favorites row and the station list share one selection
      const selection = useSelection(
        () => sortedStations.value,
        (station) => station.remoteUuid,
      )
      const favoriteAll = (favorited: boolean) => (items: RadioStation[]) =>
        forEachItem(
          items.filter((st) => !!st.favorited !== favorited),
          async (st) => {
            await axios.put(`/radio/stations/${st.remoteUuid}`, { station: { favorited } })
            setFavorite(st, favorited)
          },
        )
      registerSelection(
        selection,
        computed(() => {
          const items = selection.items.value
          const actions: SelectionAction<RadioStation>[] = [
            ...queueActions(radioStationToPlayable),
            playlistAction((st: RadioStation) => ({ type: 'radio' as const, id: st.remoteUuid })),
          ]
          if (items.some((st) => !st.favorited)) {
            actions.push({
              id: 'favorite',
              label: t('jukebox', 'Add to favorites'),
              icon: markRaw(StarIcon),
              run: favoriteAll(true),
            })
          }
          if (items.some((st) => st.favorited)) {
            actions.push({
              id: 'unfavorite',
              label: t('jukebox', 'Remove from favorites'),
              icon: markRaw(StarOutlineIcon),
              run: favoriteAll(false),
            })
          }
          actions.push({
            id: 'remove',
            label: t('jukebox', 'Remove'),
            icon: markRaw(DeleteIcon),
            danger: true,
            run: (items: RadioStation[]) =>
              forEachItem(items, async (st) => {
                await axios.delete(`/radio/stations/${st.remoteUuid}`)
                removeStation(st)
              }),
          })
          return actions
        }),
      )

      return {
        playback,
        selection,
        groupFilter,
        allGroups,
        groupOptions,
        shownStations,
        editingGroups,
        storeGroups,
        saveGroups,
        stationsLoader,
        favoritesLoader,
        errorMessage,
        t,
        stations,
        favorites,
        sortedFavorites,
        sort,
        tryingStation,
        browseRows,
        browseLoading,
        browseFailed,
        loadBrowse,
        genres,
        activeGenre,
        browseGenre,
        clearSearch,
        searchField,
        searchTerm,
        searching,
        searchLoading,
        searchFailed,
        shownResults,
        performSearch,
        focusSearch,
        searchIsUrl,
        savingStream,
        saveStream,
        playStation,
        removeStation,
        setFavorite,
        playNext,
        addToQueue,
      }
    },
  })
</script>

<style scoped lang="scss">
  .section-error p {
    margin-bottom: 0.5rem;
  }

  .stream-link p {
    margin-bottom: 0.5rem;
  }

  .station-search {
    max-width: 480px;
    margin-bottom: 1rem;
  }

  .radio-station-list {
    display: flex;
    flex-wrap: wrap;
  }

  h4 {
    display: flex;
    gap: 1rem;
    align-items: center;
  }

  // One row each, scrolled sideways, so the saved stations stay near the top
  .station-row {
    display: flex;
    overflow-x: auto;
    scrollbar-width: thin;

    > * {
      flex: 0 0 auto;
    }
  }

  .genres {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    margin-bottom: 1rem;
  }

  .group-filter {
    display: flex;
    flex-wrap: wrap;
    margin-bottom: 1rem;
  }
</style>
