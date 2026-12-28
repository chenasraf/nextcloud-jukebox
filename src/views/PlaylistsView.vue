<template>
  <Page
    placeholder="row"
    :loader="loader"
    :error-message="t('jukebox', 'Couldn’t load your playlists')">
    <template #title>{{ t('jukebox', 'Playlists') }}</template>

    <form class="new-playlist" @submit.prevent="create">
      <NcTextField
        v-model="newName"
        :label="t('jukebox', 'New playlist')"
        :placeholder="t('jukebox', 'Name it')" />
      <NcButton type="submit" variant="primary" :disabled="creating || !newName.trim()">
        <template #icon><Plus :size="20" /></template>
        {{ t('jukebox', 'Create') }}
      </NcButton>
      <NcButton variant="secondary" @click="smartOpen = true">
        <template #icon><AutoFix :size="20" /></template>
        {{ t('jukebox', 'New smart playlist') }}
      </NcButton>
    </form>

    <SmartRulesDialog v-if="smartOpen" @save="createSmart" @close="smartOpen = false" />

    <ul v-if="playlists.length" class="playlist-list">
      <NcListItem
        v-for="playlist in playlists"
        :key="playlist.id"
        :name="playlist.name"
        :bold="false"
        :to="`/playlists/${playlist.id}`">
        <template #icon>
          <AutoFix v-if="playlist.rules" :size="32" />
          <PlaylistMusic v-else :size="32" />
        </template>
        <template #subname>
          {{
            playlist.rules
              ? t('jukebox', 'Smart playlist')
              : n('jukebox', '%n item', '%n items', playlist.items)
          }}
        </template>
      </NcListItem>
    </ul>

    <NcEmptyContent
      v-else
      :name="t('jukebox', 'No playlists yet')"
      :description="
        t(
          'jukebox',
          'Make one here, or use “Add to playlist…” on any song, episode, video or station.',
        )
      ">
      <template #icon><PlaylistMusic /></template>
    </NcEmptyContent>
  </Page>
</template>

<script lang="ts">
  import { defineComponent, ref } from 'vue'
  import { useRouter } from 'vue-router'
  import { n, t } from '@nextcloud/l10n'
  import { showError } from '@nextcloud/dialogs'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
  import NcListItem from '@nextcloud/vue/components/NcListItem'
  import NcTextField from '@nextcloud/vue/components/NcTextField'
  import PlaylistMusic from '@icons/PlaylistMusic.vue'
  import Plus from '@icons/Plus.vue'
  import { axios } from '@/axios'
  import { useLoader } from '@/composables/useLoader'
  import type { PlaylistSummary, SmartRules } from '@/models/media'
  import AutoFix from '@icons/AutoFix.vue'
  import SmartRulesDialog from '@/components/media/SmartRulesDialog.vue'
  import Page from '@/components/Page.vue'

  export default defineComponent({
    name: 'PlaylistsView',
    components: {
      AutoFix,
      SmartRulesDialog,
      Page,
      NcButton,
      NcEmptyContent,
      NcListItem,
      NcTextField,
      PlaylistMusic,
      Plus,
    },
    setup() {
      const router = useRouter()
      const playlists = ref<PlaylistSummary[]>([])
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

      return { playlists, loader, newName, creating, create, smartOpen, createSmart, n, t }
    },
  })
</script>

<style scoped lang="scss">
  .new-playlist {
    display: flex;
    align-items: flex-end;
    gap: 0.5rem;
    max-width: 30rem;
    margin-bottom: 1rem;
  }

  .playlist-list {
    padding: 0;
    margin: 0;
  }
</style>
