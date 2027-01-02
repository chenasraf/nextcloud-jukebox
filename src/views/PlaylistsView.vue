<template>
  <Page
    placeholder="row"
    :loader="loader"
    :error-message="t('jukebox', 'Couldn’t load your playlists')">
    <template #title>{{ t('jukebox', 'Playlists') }}</template>
    <template v-if="playlists.length" #title-actions><SortMenu :sort="sort" /></template>

    <form class="new-playlist" @submit.prevent="create">
      <NcTextField
        v-model="newName"
        :label="t('jukebox', 'New playlist')"
        :placeholder="t('jukebox', 'Name it')" />
      <NcButton type="submit" variant="primary" :disabled="creating || !newName.trim()">
        <template #icon><Plus :size="20" /></template>
        {{ t('jukebox', 'Create') }}
      </NcButton>
      <input
        ref="m3uInput"
        type="file"
        accept=".m3u,.m3u8,audio/x-mpegurl,audio/mpegurl"
        class="hidden-input"
        @change="importM3u" />
      <NcButton variant="secondary" :disabled="importing" @click="m3uInput?.click()">
        <template #icon><FileUploadOutline :size="20" /></template>
        {{ t('jukebox', 'Import from a file') }}
      </NcButton>
      <NcButton variant="secondary" @click="smartOpen = true">
        <template #icon><AutoFix :size="20" /></template>
        {{ t('jukebox', 'New smart playlist') }}
      </NcButton>
    </form>

    <SmartRulesDialog v-if="smartOpen" @save="createSmart" @close="smartOpen = false" />

    <ul v-if="ownPlaylists.length" class="playlist-list">
      <SelectableItem
        v-for="playlist in ownPlaylists"
        :key="playlist.id"
        :selection="selection"
        :item-key="String(playlist.id)">
        <NcListItem :name="playlist.name" :bold="false" :to="`/playlists/${playlist.id}`">
          <template #icon>
            <AutoFix v-if="playlist.rules" :size="32" />
            <PlaylistPlay v-else :size="32" />
          </template>
          <template #subname>
            {{
              playlist.rules
                ? t('jukebox', 'Smart playlist')
                : n('jukebox', '%n item', '%n items', playlist.items)
            }}
          </template>
        </NcListItem>
      </SelectableItem>
    </ul>
    <p v-if="ownPlaylists.length" class="dav-hint">
      {{ t('jukebox', 'Other players can open these playlists from this WebDAV address:') }}
      <code>{{ davAddress }}</code>
    </p>

    <template v-if="sharedPlaylists.length">
      <h4 class="shared-heading">{{ t('jukebox', 'Shared with you') }}</h4>
      <ul class="playlist-list">
        <NcListItem
          v-for="playlist in sharedPlaylists"
          :key="playlist.id"
          :name="playlist.name"
          :bold="false"
          :to="`/playlists/${playlist.id}`">
          <template #icon>
            <AccountMultiple :size="32" />
          </template>
          <template #subname>
            {{
              t('jukebox', 'From {owner}', { owner: playlist.ownerName ?? '' }) +
              ' · ' +
              n('jukebox', '%n item', '%n items', playlist.items)
            }}
          </template>
        </NcListItem>
      </ul>
    </template>

    <NcEmptyContent
      v-if="!playlists.length"
      :name="t('jukebox', 'No playlists yet')"
      :description="
        t(
          'jukebox',
          'Make one here, or use “Add to playlist…” on any song, episode, video, station or audiobook chapter.',
        )
      ">
      <template #icon><PlaylistPlay /></template>
    </NcEmptyContent>
  </Page>
</template>

<script lang="ts">
  import { generateRemoteUrl } from '@nextcloud/router'
  import { computed, defineComponent, ref } from 'vue'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection } from '@/composables/useSelection'
  import { pickActions } from '@/utils/selectionActions'
  import { useRouter } from 'vue-router'
  import { n, t } from '@nextcloud/l10n'
  import { showError, showSuccess, showWarning } from '@nextcloud/dialogs'
  import FileUploadOutline from '@icons/FileUploadOutline.vue'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
  import NcListItem from '@nextcloud/vue/components/NcListItem'
  import NcTextField from '@nextcloud/vue/components/NcTextField'
  import PlaylistPlay from '@icons/PlaylistPlay.vue'
  import AccountMultiple from '@icons/AccountMultiple.vue'
  import Plus from '@icons/Plus.vue'
  import { axios } from '@/axios'
  import { useLoader } from '@/composables/useLoader'
  import type { PlaylistSummary, SmartRules } from '@/models/media'
  import AutoFix from '@icons/AutoFix.vue'
  import SmartRulesDialog from '@/components/media/SmartRulesDialog.vue'
  import Page from '@/components/Page.vue'
  import SortMenu from '@/components/SortMenu.vue'
  import { useSort } from '@/composables/useSort'
  import { byNumber, byText, thenBy } from '@/utils/sorting'

  const byName = byText((playlist: PlaylistSummary) => playlist.name)

  export default defineComponent({
    name: 'PlaylistsView',
    components: {
      SelectableItem,
      SortMenu,
      FileUploadOutline,
      AutoFix,
      SmartRulesDialog,
      Page,
      NcButton,
      NcEmptyContent,
      NcListItem,
      NcTextField,
      PlaylistPlay,
      Plus,
      AccountMultiple,
    },
    setup() {
      const router = useRouter()
      const playlists = ref<PlaylistSummary[]>([])
      const sort = useSort<PlaylistSummary>('sort_playlists', [
        { value: 'name', label: t('jukebox', 'Name'), compare: byName },
        {
          value: 'updated',
          label: t('jukebox', 'Recently changed'),
          compare: thenBy(
            byNumber((playlist) => playlist.updated, true),
            byName,
          ),
        },
        {
          value: 'items',
          label: t('jukebox', 'Most items'),
          compare: thenBy(
            byNumber((playlist) => playlist.items, true),
            byName,
          ),
        },
      ])
      const sorted = computed(() => sort.apply(playlists.value))
      const ownPlaylists = computed(() => sorted.value.filter((p) => !p.shared))
      const sharedPlaylists = computed(() => sorted.value.filter((p) => p.shared))
      const loader = useLoader(
        async () => {
          const res = await axios.get('/playlists')
          playlists.value = res.data.playlists
        },
        { label: 'playlists' },
      )

      const newName = ref('')
      const creating = ref(false)
      const create = async () => {
        if (!newName.value.trim()) return
        creating.value = true
        try {
          const res = await axios.post('/playlists', { name: newName.value })
          router.push(`/playlists/${res.data.playlist.id}`)
        } catch (err) {
          console.error('Failed to create playlist:', err)
          showError(t('jukebox', 'Couldn’t create the playlist'))
        } finally {
          creating.value = false
        }
      }

      const smartOpen = ref(false)
      const createSmart = async (rules: SmartRules, name: string) => {
        try {
          const res = await axios.post('/playlists', { name, rules })
          smartOpen.value = false
          router.push(`/playlists/${res.data.playlist.id}`)
        } catch (err) {
          console.error('Failed to create smart playlist:', err)
          showError(t('jukebox', 'Couldn’t create the playlist'))
        }
      }

      // An M3U/M3U8 from another player becomes a playlist of whatever it lists that's in the library
      const m3uInput = ref<HTMLInputElement | null>(null)
      const importing = ref(false)
      const importM3u = async () => {
        const file = m3uInput.value?.files?.[0]
        if (!file) return
        importing.value = true
        try {
          const res = await axios.post('/playlists/import', {
            name: file.name.replace(/\.m3u8?$/i, ''),
            m3u: await file.text(),
          })
          const { matched, total } = res.data
          if (matched < total) {
            showWarning(
              t(
                'jukebox',
                'Found {matched} of {total} in your library',
                { matched, total },
                { escape: false },
              ),
            )
          } else {
            showSuccess(n('jukebox', 'Imported %n item', 'Imported %n items', matched))
          }
          router.push(`/playlists/${res.data.playlist.id}`)
        } catch (err) {
          console.error('Failed to import playlist:', err)
          showError(t('jukebox', 'Couldn’t import that file'))
        } finally {
          importing.value = false
          if (m3uInput.value) m3uInput.value.value = ''
        }
      }

      // Read by other players with the user's Nextcloud login

      const davAddress = generateRemoteUrl('dav/jukebox-playlists/')

      const selection = useSelection(
        () => ownPlaylists.value,
        (playlist: PlaylistSummary) => String(playlist.id),
      )
      registerSelection(
        selection,
        computed(() =>
          pickActions((playlist: PlaylistSummary) => ({ type: 'playlist', id: playlist.id })),
        ),
      )

      return {
        selection,
        ownPlaylists,
        sharedPlaylists,
        davAddress,
        playlists,
        sort,
        loader,
        newName,
        creating,
        create,
        smartOpen,
        createSmart,
        m3uInput,
        importing,
        importM3u,
        n,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .shared-heading {
    margin: 1.5rem 1rem 0;
  }

  .dav-hint {
    margin-top: 1rem;
    color: var(--color-text-maxcontrast);

    code {
      user-select: all;
      word-break: break-all;
    }
  }

  .new-playlist {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: 0.5rem;
    margin-bottom: 1rem;

    // The name field takes what's left; buttons keep their labels whole
    > :first-child {
      flex: 0 1 18rem;
      min-width: 12rem;
    }

    :deep(.button-vue) {
      flex-shrink: 0;
    }
  }

  .playlist-list {
    padding: 0;
    margin: 0;
  }

  .hidden-input {
    display: none;
  }
</style>
