<template>
  <div class="radio-card" data-context-menu :style="{ width }" @click="onPlay">
    <div class="cover-wrap">
      <img
        v-if="station.favicon"
        :src="station.favicon"
        alt="Favicon"
        width="128"
        height="128"
        class="cover" />
      <div v-else class="cover cover--empty"><RadioTower :size="64" /></div>
      <PlayStateOverlay :state="playState" :icon-size="56" />
    </div>
    <div class="metadata-container">
      <div class="metadata">
        <div class="title">{{ station.name || 'Untitled Station' }}</div>
        <div v-if="nowPlaying" class="meta now-playing" :title="nowPlaying">
          <MusicNote :size="14" />
          <span class="now-playing__text">{{ nowPlaying }}</span>
        </div>
        <div class="meta meta--clip" v-else-if="station.country || station.language">
          {{ [station.country, station.language].filter(Boolean).join(' · ') }}
        </div>
      </div>
      <div>
        <NcButton
          v-if="saved"
          :aria-label="
            station.favorited
              ? t('jukebox', 'Remove from favorites')
              : t('jukebox', 'Add to favorites')
          "
          :disabled="busy !== null"
          @click.stop="setFavorite(station, !station.favorited)">
          <template #icon>
            <NcLoadingIcon v-if="busy === 'favorite'" :size="20" />
            <Star v-else-if="station.favorited" :size="20" />
            <StarOutline v-else :size="20" />
          </template>
        </NcButton>
        <SaveStationButton v-else :station="station" />

        <NcActions class="actions-button" @click.stop="null">
          <slot name="actions-start" />

          <NcActionButton v-if="!disablePlay" @click.stop="onPlay">
            <template #icon>
              <Play :size="20" />
            </template>
            Play
          </NcActionButton>

          <NcActionButton v-if="!disablePlayNext" @click.stop="onPlayNext">
            <template #icon>
              <SkipNext :size="20" />
            </template>
            Play Next
          </NcActionButton>

          <NcActionButton v-if="!disableAddToQueue" @click.stop="onAddToQueue">
            <template #icon>
              <PlaylistPlus :size="20" />
            </template>
            Add to Queue
          </NcActionButton>

          <NcActionButton
            v-if="saved"
            close-after-click
            @click.stop="addToPlaylist([{ type: 'radio', id: station.remoteUuid }])">
            <template #icon>
              <PlaylistStar :size="20" />
            </template>

            {{ t('jukebox', 'Add to playlist…') }}
          </NcActionButton>

          <NcActionButton
            v-if="saved"
            close-after-click
            @click.stop="$emit('edit-groups', station)">
            <template #icon><TagMultipleOutline :size="20" /></template>
            {{ t('jukebox', 'Groups…') }}
          </NcActionButton>

          <NcActionButton
            v-if="saved && !disableDelete"
            :disabled="busy !== null"
            @click.stop="remove(station)">
            <template #icon>
              <NcLoadingIcon v-if="busy === 'remove'" :size="20" />
              <Delete v-else :size="20" />
            </template>
            Remove
          </NcActionButton>

          <slot name="actions-end" />
        </NcActions>
      </div>
    </div>
  </div>
</template>

<script lang="ts">
  import PlaylistStar from '@icons/PlaylistStar.vue'
  import { useAddToPlaylist } from '@/composables/useAddToPlaylist'
  import MusicNote from '@icons/MusicNote.vue'
  import TagMultipleOutline from '@icons/TagMultipleOutline.vue'
  import { useRadioNowPlaying } from '@/composables/useRadioNowPlaying'
  import { defineComponent, ref, type PropType, computed } from 'vue'
  import { showError } from '@nextcloud/dialogs'
  import { t } from '@nextcloud/l10n'
  import { axios } from '@/axios'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import NcActions from '@nextcloud/vue/components/NcActions'
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'
  import RadioTower from '@icons/RadioTower.vue'
  import Star from '@icons/Star.vue'
  import StarOutline from '@icons/StarOutline.vue'
  import SkipNext from '@icons/SkipNext.vue'
  import Play from '@icons/Play.vue'
  import PlaylistPlus from '@icons/PlaylistPlus.vue'
  import Delete from '@icons/Delete.vue'
  import type { RadioStation } from '@/models/media'
  import { playStateOf } from '@/composables/useNowPlaying'
  import { useRadioStations } from '@/composables/useRadioStations'
  import PlayStateOverlay from '@/components/media/PlayStateOverlay.vue'
  import SaveStationButton from '@/components/media/SaveStationButton.vue'

  export default defineComponent({
    name: 'RadioStationCardItem',
    props: {
      station: {
        type: Object as PropType<RadioStation>,
        required: true,
      },
      width: {
        type: String,
        default: '256px',
      },
      disablePlay: {
        type: Boolean,
        default: false,
      },
      disablePlayNext: {
        type: Boolean,
        default: false,
      },
      disableAddToQueue: {
        type: Boolean,
        default: false,
      },
      disableDelete: {
        type: Boolean,
        default: false,
      },
    },
    emits: [
      'click',
      'remove',
      'favorite',
      'unfavorite',
      'play-next',
      'add-to-queue',
      'edit-groups',
    ],
    components: {
      PlayStateOverlay,
      PlaylistStar,
      MusicNote,
      TagMultipleOutline,
      RadioTower,
      Star,
      StarOutline,
      NcButton,
      SaveStationButton,
      Play,
      SkipNext,
      PlaylistPlus,
      Delete,
      NcActions,
      NcActionButton,
      NcLoadingIcon,
    },
    setup(props, { emit }) {
      const onPlay = () => emit('click')
      const radioStations = useRadioStations()
      // A search result has no id of its own, and a queued unsaved station goes by
      // its radio-browser id; a station saved elsewhere shows as saved
      const saved = computed(
        () =>
          typeof props.station.id === 'number' || radioStations.isSaved(props.station.remoteUuid),
      )
      const playState = computed(() =>
        playStateOf({ type: 'radio', id: props.station.id, remoteUuid: props.station.remoteUuid }),
      )
      const radio = useRadioNowPlaying()
      // The song, on the card of the station that's playing
      const nowPlaying = computed(() =>
        radio.station.value === String(props.station.remoteUuid) ? radio.title.value : null,
      )
      const onPlayNext = () => emit('play-next', props.station)
      const onAddToQueue = () => emit('add-to-queue', props.station)

      // One request at a time per card, so a double click can't send twice
      const busy = ref<'favorite' | 'remove' | null>(null)
      const nameOf = (station: RadioStation) => station.name || t('jukebox', 'this station')

      // The star flips straight away and flips back if the server says no
      const setFavorite = async (station: RadioStation, favorited: boolean) => {
        if (busy.value) return
        busy.value = 'favorite'
        station.favorited = favorited
        try {
          await axios.put(`/radio/stations/${station.remoteUuid}`, { station: { favorited } })
          emit(favorited ? 'favorite' : 'unfavorite', station)
        } catch (err) {
          console.error('Failed to favorite radio station:', err)
          station.favorited = !favorited
          showError(
            favorited
              ? t(
                  'jukebox',
                  'Couldn’t add {name} to your favorites',
                  { name: nameOf(station) },
                  { escape: false },
                )
              : t(
                  'jukebox',
                  'Couldn’t remove {name} from your favorites',
                  {
                    name: nameOf(station),
                  },
                  { escape: false },
                ),
          )
        } finally {
          busy.value = null
        }
      }

      const remove = async (station: RadioStation) => {
        if (busy.value) return
        busy.value = 'remove'
        try {
          await axios.delete(`/radio/stations/${station.remoteUuid}`)
          radioStations.forget(station.remoteUuid)
          emit('remove', station)
        } catch (err) {
          console.error('Failed to remove radio station:', err)
          showError(
            t('jukebox', 'Couldn’t remove {name}', { name: nameOf(station) }, { escape: false }),
          )
        } finally {
          busy.value = null
        }
      }

      return {
        saved,
        playState,
        addToPlaylist: useAddToPlaylist().addToPlaylist,
        nowPlaying,
        busy,
        onPlay,
        onPlayNext,
        onAddToQueue,
        setFavorite,
        remove,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .radio-card {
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

    .cover-wrap {
      position: relative;
      display: flex;
      flex-shrink: 0;
      border-radius: 8px;
    }

    .cover {
      border-radius: 8px;
      object-fit: cover;

      // Same size as a real cover, so cards with and without one line up
      &--empty {
        width: 128px;
        height: 128px;
        display: flex;
        align-items: center;
        justify-content: center;
        background-color: var(--color-background-dark);
        color: var(--color-text-maxcontrast);
      }
    }

    // min-width lets a long name shrink to the card instead of running into the next one
    .metadata {
      margin-top: 0.5rem;
      flex: 1;
      min-width: 0;

      .title {
        font-weight: bold;
        font-size: 1.1rem;
        display: -webkit-box;
        -webkit-box-orient: vertical;
        -webkit-line-clamp: 2;
        line-clamp: 2;
        overflow: hidden;
        overflow-wrap: anywhere;
      }

      .meta--clip {
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
      }

      .meta {
        font-size: 0.85rem;
        color: var(--color-text-maxcontrast);
      }
    }

    .metadata-container {
      display: flex;
      width: 100%;
      gap: 0.5rem;
    }

    .actions-button {
      position: absolute;
      top: 0.5rem;
      right: 0.5rem;
      transition: opacity 0.3s ease-in-out;
      opacity: 0;
    }

    &:hover .actions-button {
      opacity: 1;
    }
  }

  .now-playing {
    display: flex;
    align-items: center;
    gap: 0.25rem;
    min-width: 0;
  }

  // An ellipsis needs the text in its own box; the flex row around it can't show one
  .now-playing__text {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
</style>
