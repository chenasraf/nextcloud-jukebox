<template>
  <Page placeholder="card" :loader="stationsLoader" :error-message="errorMessage">
    <template #title> Radio Stations </template>

    <SearchRadioStationModal
      v-if="isSearchModalOpen"
      @add-station="addStation"
      @close="isSearchModalOpen = false"
      :stations="stations" />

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
          v-for="station in favorites"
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
      <h4>
        My Stations

        <NcButton @click="isSearchModalOpen = true">
          <template #icon>
            <Plus />
          </template>
          Add
        </NcButton>
      </h4>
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

    <NcEmptyContent
      v-if="!favorites.length && !stations.length && !favoritesLoader.loading"
      :name="t('jukebox', 'No stations yet')"
      :description="
        t('jukebox', 'Find radio stations from around the world and keep the ones you like here.')
      ">
      <template #icon><Radio /></template>
      <template #action>
        <NcButton variant="primary" @click="isSearchModalOpen = true">
          <template #icon><Magnify :size="20" /></template>
          {{ t('jukebox', 'Search stations') }}
        </NcButton>
      </template>
    </NcEmptyContent>
  </Page>
</template>

<script lang="ts">
  import { computed, defineComponent, markRaw, ref } from 'vue'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection, type SelectionAction } from '@/composables/useSelection'
  import { forEachItem, playlistAction, queueActions } from '@/utils/selectionActions'
  import StarIcon from '@icons/Star.vue'
  import StarOutlineIcon from '@icons/StarOutline.vue'
  import DeleteIcon from '@icons/Delete.vue'
  import { t } from '@nextcloud/l10n'
  import { axios } from '@/axios'
  import { useLoader } from '@/composables/useLoader'
  import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
  import GroupsDialog from '@/components/GroupsDialog.vue'
  import Page from '@/components/Page.vue'
  import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
  import Radio from '@icons/Radio.vue'
  import Magnify from '@icons/Magnify.vue'
  import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
  import Refresh from '@icons/Refresh.vue'
  import RadioStationCardItem from '@/components/media/RadioStationCardItem.vue'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import SearchRadioStationModal from '@/components/media/SearchRadioStationModal.vue'
  import Plus from '@icons/Plus.vue'
  import type { RadioStation } from '@/models/media'
  import playback, { radioStationToPlayable, toPlayable } from '@/composables/usePlayback'

  export default defineComponent({
    name: 'RadioStationsView',
    components: {
      SelectableItem,
      NcCheckboxRadioSwitch,
      GroupsDialog,
      NcEmptyContent,
      Radio,
      Magnify,
      Page,
      NcButton,
      RadioStationCardItem,
      SearchRadioStationModal,
      Plus,
      NcNoteCard,
      Refresh,
    },
    setup() {
      const stations = ref<RadioStation[]>([])
      const favorites = ref<RadioStation[]>([])
      const isSearchModalOpen = ref(false)

      const playStation = (station: RadioStation) => {
        playback.playMedia(toPlayable(station))
      }

      const addToQueue = (station: RadioStation) => {
        playback.addToQueue(toPlayable(station))
      }

      const playNext = (station: RadioStation) => {
        playback.addAsNext(toPlayable(station))
      }

      // The API pages its lists; the page shows every saved station
      const allPages = async (url: string): Promise<RadioStation[]> => {
        const limit = 200
        const all: RadioStation[] = []
        for (let offset = 0; ; offset += limit) {
          const res = await axios.get(url, { params: { offset, limit } })
          const page: RadioStation[] = res.data.stations
          all.push(...page)
          if (page.length < limit) return all
        }
      }

      const errorMessage = t('jukebox', 'Couldn’t load your radio stations')
      const stationsLoader = useLoader(
        async () => {
          stations.value = await allPages('/radio/stations')
        },
        { label: 'stations' },
      )
      // Loaded on its own so a failure here leaves the station list usable
      const favoritesLoader = useLoader(
        async () => {
          favorites.value = await allPages('/radio/favorites')
        },
        { label: 'favorite stations' },
      )

      const addStation = async (station: RadioStation) => {
        stations.value.unshift(station)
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
      const shownStations = computed(() =>
        groupFilter.value === ''
          ? stations.value
          : stations.value.filter((s) => (s.groups ?? []).includes(groupFilter.value)),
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

      const removeStation = async (station: RadioStation) => {
        try {
          const index = stations.value.findIndex((s) => s.remoteUuid === station.remoteUuid)
          if (index !== -1) {
            stations.value.splice(index, 1)
          }
          if (station.favorited) {
            setFavorite(station, false)
          }
        } catch (err) {
          console.error('Failed to remove station:', err)
        }
      }

      // The favorites row and the station list share one selection
      const selection = useSelection(
        () => stations.value,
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
        isSearchModalOpen,
        playStation,
        addStation,
        removeStation,
        setFavorite,
        playNext,
        addToQueue,
      }
    },
  })
</script>

<style scoped>
  .section-error p {
    margin-bottom: 0.5rem;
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

  .group-filter {
    display: flex;
    flex-wrap: wrap;
    margin-bottom: 1rem;
  }
</style>
