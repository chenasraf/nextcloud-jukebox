<template>
  <NcDialog
    :name="t('jukebox', 'Share “{name}”', { name: playlistName })"
    size="normal"
    @closing="$emit('close')">
    <p class="hint">
      {{
        t(
          'jukebox',
          'People you share with can see and play this playlist, songs and videos included, but can’t change it. They don’t get access to your files.',
        )
      }}
    </p>
    <NcSelect
      v-model="picked"
      class="picker"
      :input-label="t('jukebox', 'Share with a person or group')"
      :placeholder="t('jukebox', 'Search for people or groups')"
      :options="options"
      :loading="searching"
      :filterable="false"
      :clear-search-on-select="true"
      label="label"
      @search="search"
      @option:selected="share" />

    <ul v-if="shares.length" class="shares">
      <NcListItem v-for="share in shares" :key="share.id" :name="share.name" :bold="false" compact>
        <template #icon>
          <AccountGroup v-if="share.type === 'group'" :size="24" />
          <NcAvatar v-else :user="share.with" :size="32" :show-user-status="false" />
        </template>
        <template #subname>
          {{ share.type === 'group' ? t('jukebox', 'Group') : share.with }}
        </template>
        <template #actions>
          <NcActionButton close-after-click @click="unshare(share)">
            <template #icon><Close :size="20" /></template>
            {{ t('jukebox', 'Stop sharing') }}
          </NcActionButton>
        </template>
      </NcListItem>
    </ul>
    <p v-else-if="!loading" class="hint">{{ t('jukebox', 'Not shared with anyone yet.') }}</p>
  </NcDialog>
</template>

<script lang="ts">
  import { defineComponent, onMounted, ref } from 'vue'
  import { t } from '@nextcloud/l10n'
  import { generateOcsUrl } from '@nextcloud/router'
  import { showError } from '@nextcloud/dialogs'
  import NcDialog from '@nextcloud/vue/components/NcDialog'
  import NcSelect from '@nextcloud/vue/components/NcSelect'
  import NcListItem from '@nextcloud/vue/components/NcListItem'
  import NcAvatar from '@nextcloud/vue/components/NcAvatar'
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'
  import AccountGroup from '@icons/AccountGroup.vue'
  import Close from '@icons/Close.vue'
  import { axios } from '@/axios'

  interface Share {
    id: number
    type: 'user' | 'group'
    with: string
    name: string
  }

  interface Option {
    label: string
    type: 'user' | 'group'
    with: string
  }

  /** Nextcloud's share types, as its sharee search names them */
  const SHARE_TYPE_USER = 0
  const SHARE_TYPE_GROUP = 1

  interface Sharee {
    label: string
    value: { shareType: number; shareWith: string }
  }

  export default defineComponent({
    name: 'PlaylistShareDialog',
    components: { NcDialog, NcSelect, NcListItem, NcAvatar, NcActionButton, AccountGroup, Close },
    props: {
      playlistId: { type: Number, required: true },
      playlistName: { type: String, required: true },
    },
    emits: ['close'],
    setup(props) {
      const shares = ref<Share[]>([])
      const loading = ref(true)
      onMounted(async () => {
        try {
          const res = await axios.get(`/playlists/${props.playlistId}/shares`)
          shares.value = res.data.shares
        } catch {
          showError(t('jukebox', 'Couldn’t load who this is shared with'))
        } finally {
          loading.value = false
        }
      })

      // Nextcloud's own search for people to share with, so its sharing rules
      // (only within groups, no enumeration, …) apply here too
      const options = ref<Option[]>([])
      const searching = ref(false)
      let searchTimer: number | undefined
      const search = (query: string) => {
        window.clearTimeout(searchTimer)
        if (query.trim().length < 1) {
          options.value = []
          return
        }
        searchTimer = window.setTimeout(async () => {
          searching.value = true
          try {
            const res = await axios.get(generateOcsUrl('/apps/files_sharing/api/v1/sharees'), {
              params: {
                format: 'json',
                search: query.trim(),
                itemType: 'file',
                perPage: 20,
                shareType: [SHARE_TYPE_USER, SHARE_TYPE_GROUP],
              },
            })
            const data = res.data.ocs.data
            const found: Sharee[] = [
              ...(data.exact?.users ?? []),
              ...(data.exact?.groups ?? []),
              ...(data.users ?? []),
              ...(data.groups ?? []),
            ]
            const taken = new Set(shares.value.map((s) => `${s.type}:${s.with}`))
            const seen = new Set<string>()
            options.value = found
              .map((s) => ({
                label: s.label,
                type: s.value.shareType === SHARE_TYPE_GROUP ? 'group' : 'user',
                with: s.value.shareWith,
              }))
              .filter((o): o is Option => {
                const key = `${o.type}:${o.with}`
                if (taken.has(key) || seen.has(key)) return false
                seen.add(key)
                return true
              })
          } catch {
            options.value = []
          } finally {
            searching.value = false
          }
        }, 250)
      }

      const picked = ref<Option | null>(null)
      const share = async (option: Option) => {
        picked.value = null
        try {
          const res = await axios.post(`/playlists/${props.playlistId}/shares`, {
            type: option.type,
            with: option.with,
          })
          const added: Share = res.data.share
          if (!shares.value.some((s) => s.id === added.id)) shares.value.push(added)
          options.value = options.value.filter(
            (o) => !(o.type === option.type && o.with === option.with),
          )
        } catch {
          showError(t('jukebox', 'Couldn’t share the playlist'))
        }
      }

      const unshare = async (target: Share) => {
        try {
          await axios.delete(`/playlists/${props.playlistId}/shares/${target.id}`)
          shares.value = shares.value.filter((s) => s.id !== target.id)
        } catch {
          showError(t('jukebox', 'Couldn’t stop sharing'))
        }
      }

      return { t, shares, loading, options, searching, search, picked, share, unshare }
    },
  })
</script>

<style scoped lang="scss">
  .hint {
    color: var(--color-text-maxcontrast);
    margin-bottom: 0.75rem;
  }

  .picker {
    width: 100%;
  }

  .shares {
    margin: 0.75rem 0 1rem;
  }
</style>
