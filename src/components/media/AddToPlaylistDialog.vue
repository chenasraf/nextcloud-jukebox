<template>
  <NcDialog
    v-if="pending.length"
    :name="
      n('jukebox', 'Add to a playlist', 'Add {count} to a playlist', pending.length, {
        count: pending.length,
      })
    "
    size="small"
    @closing="close">
    <NcLoadingIcon v-if="loading" :size="32" />
    <ul v-else class="playlist-choices">
      <li v-for="playlist in playlists" :key="playlist.id">
        <NcButton
          variant="tertiary"
          wide
          alignment="start"
          :disabled="saving"
          @click="addTo(playlist)">
          <template #icon><PlaylistMusic :size="20" /></template>
          {{ playlist.name }}
          <span class="muted">{{ n('jukebox', '%n item', '%n items', playlist.items) }}</span>
        </NcButton>
      </li>
    </ul>
    <form class="new-playlist" @submit.prevent="createWith">
      <NcTextField
        v-model="newName"
        :label="t('jukebox', 'New playlist')"
        :placeholder="t('jukebox', 'Name it')"
        @keydown.esc="close" />
      <NcButton type="submit" variant="primary" :disabled="saving || !newName.trim()">
        {{ t('jukebox', 'Create') }}
      </NcButton>
    </form>
  </NcDialog>
</template>

<script lang="ts">
  import { defineComponent, ref, watch } from 'vue'
  import { n, t } from '@nextcloud/l10n'
  import { showError, showSuccess } from '@nextcloud/dialogs'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcDialog from '@nextcloud/vue/components/NcDialog'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import NcTextField from '@nextcloud/vue/components/NcTextField'
  import PlaylistMusic from '@icons/PlaylistMusic.vue'
  import { axios } from '@/axios'
  import { useAddToPlaylist } from '@/composables/useAddToPlaylist'
  import type { PlaylistSummary } from '@/models/media'

  export default defineComponent({
    name: 'AddToPlaylistDialog',
    components: { NcButton, NcDialog, NcLoadingIcon, NcTextField, PlaylistMusic },
    setup() {
      const { pending, close } = useAddToPlaylist()
      const playlists = ref<PlaylistSummary[]>([])
      const loading = ref(false)
      const saving = ref(false)
      const newName = ref('')

      watch(pending, async (items) => {
        if (!items.length) return
        newName.value = ''
        loading.value = true
        try {
          const res = await axios.get('/playlists')
          // A smart playlist fills itself from its rules
          playlists.value = res.data.playlists.filter((p: PlaylistSummary) => !p.rules && !p.shared)
        } catch (err) {
          console.error('Failed to load playlists:', err)
        } finally {
          loading.value = false
        }
      })

      const done = (name: string, added: number) => {
        if (added > 0) {
          showSuccess(
            n(
              'jukebox',
              'Added to {name}',
              'Added {count} to {name}',
              added,
              { name, count: added },
              { escape: false },
            ),
          )
        } else {
          showError(t('jukebox', 'Nothing could be added'))
        }
        close()
      }

      const addTo = async (playlist: PlaylistSummary) => {
        saving.value = true
        try {
          const res = await axios.post(`/playlists/${playlist.id}/items`, { items: pending.value })
          done(playlist.name, res.data.added)
        } catch (err) {
          console.error('Failed to add to playlist:', err)
          showError(t('jukebox', 'Couldn’t add to the playlist'))
        } finally {
          saving.value = false
        }
      }

      const createWith = async () => {
        if (!newName.value.trim()) return
        saving.value = true
        try {
          const res = await axios.post('/playlists', { name: newName.value, items: pending.value })
          done(res.data.playlist.name, res.data.playlist.items)
        } catch (err) {
          console.error('Failed to create playlist:', err)
          showError(t('jukebox', 'Couldn’t create the playlist'))
        } finally {
          saving.value = false
        }
      }

      return { pending, playlists, loading, saving, newName, addTo, createWith, close, n, t }
    },
  })
</script>

<style scoped lang="scss">
  .playlist-choices {
    list-style: none;
    padding: 0;
    margin: 0 0 1rem;
    max-height: 40vh;
    overflow-y: auto;
  }

  .muted {
    color: var(--color-text-maxcontrast);
    margin-inline-start: 0.5rem;
    font-weight: normal;
  }

  .new-playlist {
    display: flex;
    align-items: flex-end;
    gap: 0.5rem;
    padding-bottom: 1rem;

    // The field gives way, not the button: a squeezed button cuts its label short
    > :first-child {
      flex: 1 1 auto;
      min-width: 0;
    }

    > .button-vue {
      flex-shrink: 0;
    }
  }
</style>
