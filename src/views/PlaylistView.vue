<template>
  <Page
    placeholder="row"
    :loader="loader"
    :error-message="t('jukebox', 'Couldn’t load this playlist')"
    back-to="/playlists"
    :back-label="t('jukebox', 'Back to playlists')">
    <template #title>{{ playlist?.name || t('jukebox', 'Playlist') }}</template>

    <div v-if="playlist" class="playlist-header">
      <NcButton
        variant="primary"
        :disabled="!entries.some(isAvailable)"
        @click="playFrom(resumeIndex)">
        <template #icon><Play :size="20" /></template>
        {{ resumeIndex > 0 ? t('jukebox', 'Continue') : t('jukebox', 'Play') }}
      </NcButton>
      <NcButton variant="secondary" :disabled="!entries.some(isAvailable)" @click="shuffleAll">
        <template #icon><ShuffleVariant :size="20" /></template>
        {{ t('jukebox', 'Shuffle') }}
      </NcButton>
      <NcButton v-if="resumeIndex > 0" variant="secondary" @click="playFrom(0)">
        <template #icon><Replay :size="20" /></template>
        {{ t('jukebox', 'From the start') }}
      </NcButton>
      <span class="muted">{{ n('jukebox', '%n item', '%n items', entries.length) }}</span>
      <span v-if="playlist.shared" class="muted shared-by">
        <AccountMultiple :size="16" />
        {{ t('jukebox', 'Shared by {owner}', { owner: playlist.ownerName ?? '' }) }}
      </span>
      <NcActions :aria-label="t('jukebox', 'Playlist actions')">
        <NcActionButton v-if="!playlist.shared" close-after-click @click="sharing = true">
          <template #icon><ShareVariant :size="20" /></template>
          {{ t('jukebox', 'Share…') }}
        </NcActionButton>
        <NcActionButton
          v-if="playlist.rules && !playlist.shared"
          close-after-click
          @click="editingRules = true">
          <template #icon><AutoFix :size="20" /></template>
          {{ t('jukebox', 'Edit rules') }}
        </NcActionButton>
        <NcActionLink :href="m3uUrl" download>
          <template #icon><FileDownloadOutline :size="20" /></template>
          {{ t('jukebox', 'Download as M3U') }}
        </NcActionLink>
        <NcActionButton v-if="!playlist.shared" close-after-click @click="rename">
          <template #icon><Pencil :size="20" /></template>
          {{ t('jukebox', 'Rename') }}
        </NcActionButton>
        <NcActionButton v-if="!playlist.shared" close-after-click @click="remove">
          <template #icon><Delete :size="20" /></template>
          {{ t('jukebox', 'Delete playlist') }}
        </NcActionButton>
      </NcActions>
    </div>

    <p v-if="playlist?.rules" class="rules-summary">
      <AutoFix :size="16" />
      {{ rulesSummary }}
    </p>

    <ol v-if="entries.length" class="entries">
      <!-- The position is in the key: the list item doesn't redraw its number when only moved -->
      <li
        v-for="(entry, index) in entries"
        :key="`${entry.itemId}-${index}`"
        class="entry-row"
        :class="{
          dragging: dragFrom !== null && dragged.includes(index),
          'drop-before': dropAt === index,
          'drop-after': dropAt === index + 1 && index === entries.length - 1,
        }"
        @dragover="onDragOver(index, $event)"
        @drop.prevent="onDrop">
        <span
          v-if="editable"
          class="drag-handle"
          draggable="true"
          :title="t('jukebox', 'Drag to reorder')"
          aria-hidden="true"
          @dragstart="onDragStart(index, $event)"
          @dragend="endDrag">
          <DragVertical :size="20" />
        </span>
        <SelectableItem
          class="entry-item"
          :selection="selection"
          :item-key="entryKey(entry)"
          layout="card">
          <ul class="entry-list">
            <NcListItem
              :class="{
                'entry--played': entry.media.played === true,
                'entry--unavailable': !isAvailable(entry),
              }"
              :name="entryTitle(entry)"
              :bold="false"
              :active="playStateOfEntry(entry, index) !== null"
              @click.prevent="isAvailable(entry) && playFrom(index)">
              <template #icon>
                <span class="entry-number">{{ index + 1 }}</span>
                <MediaCover
                  :src="coverFor(entry)"
                  :state="playStateOfEntry(entry, index)"
                  :hover-play="isAvailable(entry)"
                  :icon="iconFor(entry)"
                  :badge="iconFor(entry)"
                  :badge-label="kindFor(entry)" />
                <RowProgress
                  v-if="progressOf(entry, index) !== null"
                  :value="progressOf(entry, index)!"
                  :label="t('jukebox', 'Listened')" />
              </template>
              <template #subname>
                <span v-if="entry.media.played === true" class="played-badge">
                  <Check :size="14" />
                  {{ t('jukebox', 'Played') }} ·
                </span>
                <template v-if="timeLeftOf(entry, index)">
                  {{ t('jukebox', '{time} left', { time: timeLeftOf(entry, index) ?? '' }) }} ·
                </template>
                {{ entrySubtitle(entry) }}
              </template>
              <template v-if="editable || canMark(entry)" #actions>
                <template v-if="canMark(entry)">
                  <NcActionButton
                    v-if="entry.media.played !== true"
                    close-after-click
                    @click.stop="markEntries([entry], true)">
                    <template #icon><Check :size="20" /></template>
                    {{ t('jukebox', 'Mark as played') }}
                  </NcActionButton>
                  <NcActionButton
                    v-if="entry.media.played === true || entry.media.elapsed"
                    close-after-click
                    @click.stop="markEntries([entry], false)">
                    <template #icon><Undo :size="20" /></template>
                    {{ t('jukebox', 'Mark as unplayed') }}
                  </NcActionButton>
                </template>
                <template v-if="editable">
                  <NcActionButton v-if="index > 0" @click.stop="move(index, -1)">
                    <template #icon><ArrowUp :size="20" /></template>
                    {{ t('jukebox', 'Move up') }}
                  </NcActionButton>
                  <NcActionButton v-if="index < entries.length - 1" @click.stop="move(index, 1)">
                    <template #icon><ArrowDown :size="20" /></template>
                    {{ t('jukebox', 'Move down') }}
                  </NcActionButton>
                  <NcActionButton close-after-click @click.stop="removeEntry(entry)">
                    <template #icon><Delete :size="20" /></template>
                    {{ t('jukebox', 'Remove from playlist') }}
                  </NcActionButton>
                </template>
              </template>
            </NcListItem>
          </ul>
        </SelectableItem>
      </li>
    </ol>

    <NcEmptyContent
      v-else-if="playlist"
      :name="t('jukebox', 'Nothing here yet')"
      :description="t('jukebox', 'Use “Add to playlist…” on any song, episode, video or station.')">
      <template #icon><PlaylistMusic /></template>
    </NcEmptyContent>

    <NcDialog
      v-if="renaming !== null"
      :name="t('jukebox', 'Rename playlist')"
      :buttons="renameButtons"
      size="small"
      @closing="renaming = null">
      <NcTextField
        v-model="renaming"
        :label="t('jukebox', 'Name')"
        @keydown.enter.prevent="saveName" />
    </NcDialog>

    <PlaylistShareDialog
      v-if="sharing && playlist"
      :playlist-id="playlist.id"
      :playlist-name="playlist.name"
      @close="sharing = false" />

    <SmartRulesDialog
      v-if="editingRules && playlist?.rules"
      :initial="playlist.rules"
      @save="saveRules"
      @close="editingRules = false" />
  </Page>
</template>

<script lang="ts">
  import { computed, defineComponent, markRaw, ref, type Component } from 'vue'
  import SelectableItem from '@/components/SelectableItem.vue'
  import { registerSelection, useSelection } from '@/composables/useSelection'
  import {
    forEachItem,
    markActions,
    moveActions,
    playlistAction,
    queueActions,
    type MarkTarget,
  } from '@/utils/selectionActions'
  import { applyMoves } from '@/utils/reorder'
  import DragVertical from '@icons/DragVertical.vue'
  import ShuffleVariant from '@icons/ShuffleVariant.vue'
  import Check from '@icons/Check.vue'
  import RowProgress from '@/components/media/RowProgress.vue'
  import { liveElapsed, playStateOf } from '@/composables/useNowPlaying'
  import Undo from '@icons/Undo.vue'
  import type { PlaylistTarget } from '@/composables/useAddToPlaylist'
  import DeleteIcon from '@icons/Delete.vue'
  import { useRoute, useRouter } from 'vue-router'
  import { n, t } from '@nextcloud/l10n'
  import { showConfirmation, showError } from '@nextcloud/dialogs'
  import NcActionButton from '@nextcloud/vue/components/NcActionButton'
  import NcActionLink from '@nextcloud/vue/components/NcActionLink'
  import FileDownloadOutline from '@icons/FileDownloadOutline.vue'
  import NcActions from '@nextcloud/vue/components/NcActions'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
  import NcListItem from '@nextcloud/vue/components/NcListItem'
  import NcDialog from '@nextcloud/vue/components/NcDialog'
  import NcTextField from '@nextcloud/vue/components/NcTextField'
  import ArrowDown from '@icons/ArrowDown.vue'
  import ArrowUp from '@icons/ArrowUp.vue'
  import Delete from '@icons/Delete.vue'
  import Filmstrip from '@icons/Filmstrip.vue'
  import Youtube from '@icons/Youtube.vue'
  import Music from '@icons/Music.vue'
  import Pencil from '@icons/Pencil.vue'
  import Play from '@icons/Play.vue'
  import PlaylistMusic from '@icons/PlaylistMusic.vue'
  import Podcast from '@icons/Podcast.vue'
  import RadioTower from '@icons/RadioTower.vue'
  import Replay from '@icons/Replay.vue'
  import { axios } from '@/axios'
  import { useLoader } from '@/composables/useLoader'
  import playback, { type Playable } from '@/composables/usePlayback'
  import type { PlaylistEntry, PlaylistSummary, SmartRules } from '@/models/media'
  import AutoFix from '@icons/AutoFix.vue'
  import BookOpenVariant from '@icons/BookOpenVariant.vue'
  import MediaCover from '@/components/media/MediaCover.vue'
  import SmartRulesDialog from '@/components/media/SmartRulesDialog.vue'
  import PlaylistShareDialog from '@/components/media/PlaylistShareDialog.vue'
  import ShareVariant from '@icons/ShareVariant.vue'
  import AccountMultiple from '@icons/AccountMultiple.vue'
  import { formatDuration } from '@/utils/time'
  import Page from '@/components/Page.vue'

  const ICONS: Record<string, Component> = {
    track: markRaw(Music),
    podcast: markRaw(Podcast),
    video: markRaw(Filmstrip),
    youtube: markRaw(Youtube),
    radio: markRaw(RadioTower),
    chapter: markRaw(BookOpenVariant),
  }

  /** A chapter plays as part of its audiobook */
  const playableType = (type: string) => (type === 'chapter' ? 'audiobook' : type)

  const text = (value: unknown): string =>
    typeof value === 'string' ? value : typeof value === 'number' ? String(value) : ''

  export default defineComponent({
    name: 'PlaylistView',
    components: {
      RowProgress,
      Check,
      Undo,
      ShuffleVariant,
      DragVertical,
      SelectableItem,
      MediaCover,
      PlaylistShareDialog,
      ShareVariant,
      AccountMultiple,
      Page,
      NcActionButton,
      NcActionLink,
      FileDownloadOutline,
      NcActions,
      NcButton,
      NcEmptyContent,
      NcListItem,
      AutoFix,
      SmartRulesDialog,
      NcDialog,
      NcTextField,
      ArrowDown,
      ArrowUp,
      Delete,
      Pencil,
      Play,
      PlaylistMusic,
      Replay,
    },
    setup() {
      const route = useRoute()
      const router = useRouter()
      const id = Number(route.params.id)
      const playlist = ref<PlaylistSummary | null>(null)
      const entries = ref<PlaylistEntry[]>([])
      const resumeIndex = ref(0)

      const loader = useLoader(
        async () => {
          const res = await axios.get(`/playlists/${id}`)
          playlist.value = res.data.playlist
          entries.value = res.data.items
          const last = res.data.playlist.lastIndex
          resumeIndex.value = last > 0 && last < res.data.items.length ? last : 0
        },
        { label: 'playlist' },
      )

      // Each queue item knows its playlist and place in it, so the player can save where you got to
      const toPlayable = (entry: PlaylistEntry, index: number): Playable =>
        ({
          ...entry.media,
          type: playableType(entry.type),
          playlistId: id,
          playlistIndex: index,
        }) as Playable

      const isAvailable = (entry: PlaylistEntry) => entry.media.unavailable !== true
      // What can play, each keeping its place in the playlist
      const playables = () =>
        entries.value.flatMap((entry, index) =>
          isAvailable(entry) ? [{ index, item: toPlayable(entry, index) }] : [],
        )

      /** Plays from the entry at this place, or the first one after it that can play */
      const playFrom = (index: number) => {
        const list = playables()
        if (!list.length) return
        const start = list.findIndex((p) => p.index >= index)
        playback.overwriteQueue(
          list.map((p) => p.item),
          start === -1 ? 0 : start,
        )
      }
      // Turns shuffle on and starts from a random entry
      const shuffleAll = () => playback.playShuffled(playables().map((p) => p.item))

      // Whatever list it was played from: a chapter by the stretch of the book playing
      const playStateOfEntry = (entry: PlaylistEntry, index: number) =>
        playStateOf(toPlayable(entry, index))

      const entryTitle = (entry: PlaylistEntry) =>
        text(entry.media.title) || text(entry.media.name) || t('jukebox', 'Untitled')
      const entrySubtitle = (entry: PlaylistEntry) => {
        const m = entry.media
        const parts =
          entry.type === 'track'
            ? [text(m.artist), text(m.album)]
            : entry.type === 'podcast'
              ? [t('jukebox', 'Podcast episode')]
              : entry.type === 'radio'
                ? [
                    t('jukebox', 'Radio station'),
                    m.unavailable === true ? t('jukebox', 'No longer available') : text(m.country),
                  ]
                : entry.type === 'youtube'
                  ? [t('jukebox', 'YouTube'), text(m.channelName)]
                  : entry.type === 'chapter'
                    ? [text(m.album), text(m.artist)]
                    : [t('jukebox', 'Video')]
        if (typeof m.duration === 'number' && m.duration > 0) parts.push(formatDuration(m.duration))
        return parts.filter(Boolean).join(' · ')
      }
      const iconFor = (entry: PlaylistEntry) => ICONS[entry.type] ?? ICONS.track
      // Each kind keeps its picture under its own name
      const coverFor = (entry: PlaylistEntry) => {
        const m = entry.media
        const src = m.albumArt ?? m.thumbnail ?? m.image ?? m.favicon ?? m.cover
        return typeof src === 'string' && src !== '' ? src : null
      }
      const KINDS: Record<PlaylistEntry['type'], string> = {
        track: t('jukebox', 'Song'),
        podcast: t('jukebox', 'Podcast episode'),
        video: t('jukebox', 'Video'),
        youtube: t('jukebox', 'YouTube'),
        radio: t('jukebox', 'Radio station'),
        chapter: t('jukebox', 'Audiobook chapter'),
      }
      const kindFor = (entry: PlaylistEntry) => KINDS[entry.type] ?? ''

      // Only a playlist of chosen items, of your own, has an order to change
      const editable = computed(
        () => !!playlist.value && !playlist.value.rules && !playlist.value.shared,
      )
      const saveOrder = async (order: PlaylistEntry[]) => {
        const previous = entries.value
        entries.value = order
        try {
          await axios.put(`/playlists/${id}/order`, { itemIds: order.map((e) => e.itemId) })
        } catch (err) {
          console.error('Failed to reorder playlist:', err)
          entries.value = previous
          showError(t('jukebox', 'Couldn’t move it'))
        }
      }
      const move = (index: number, by: number) =>
        saveOrder(applyMoves(entries.value, [[index, index + by]]))

      // Dragging a selected row takes the whole selection along
      const dragFrom = ref<number | null>(null)
      const dropAt = ref<number | null>(null)
      const dragged = computed(() => {
        const from = dragFrom.value
        if (from === null) return []
        const entry = entries.value[from]
        if (!entry || !selection.isSelected(entryKey(entry))) return [from]
        return entries.value.flatMap((e, i) => (selection.isSelected(entryKey(e)) ? [i] : []))
      })
      const onDragStart = (index: number, event: DragEvent) => {
        dragFrom.value = index
        if (event.dataTransfer) {
          event.dataTransfer.effectAllowed = 'move'
          // Firefox starts no drag without data
          event.dataTransfer.setData('text/plain', String(index))
          const row = (event.currentTarget as HTMLElement).closest('.entry-row')
          if (row) event.dataTransfer.setDragImage(row, 16, 16)
        }
      }
      const onDragOver = (index: number, event: DragEvent) => {
        if (dragFrom.value === null) return
        event.preventDefault()
        if (event.dataTransfer) event.dataTransfer.dropEffect = 'move'
        const box = (event.currentTarget as HTMLElement).getBoundingClientRect()
        dropAt.value = event.clientY < box.top + box.height / 2 ? index : index + 1
      }
      const endDrag = () => {
        dragFrom.value = null
        dropAt.value = null
      }
      const onDrop = () => {
        const gap = dropAt.value
        const moving = dragged.value
        endDrag()
        if (gap === null || !moving.length) return
        // The rows come out, then go back in as a block where the gap was
        const block = moving.map((i) => entries.value[i]!)
        const rest = entries.value.filter((_, i) => !moving.includes(i))
        const at = gap - moving.filter((i) => i < gap).length
        const order = [...rest.slice(0, at), ...block, ...rest.slice(at)]
        if (order.some((e, i) => e !== entries.value[i])) saveOrder(order)
      }

      const removeEntry = async (entry: PlaylistEntry) => {
        try {
          await axios.delete(`/playlists/${id}/items/${entry.itemId}`)
          entries.value = entries.value.filter((e) => e.itemId !== entry.itemId)
        } catch (err) {
          console.error('Failed to remove from playlist:', err)
          showError(t('jukebox', 'Couldn’t remove it'))
        }
      }

      // A smart playlist's entries aren't stored, so they're told apart by what they hold
      const entryKey = (entry: PlaylistEntry) =>
        entry.itemId ? String(entry.itemId) : `${entry.type}:${String(entry.media.id)}`
      const selection = useSelection(() => entries.value, entryKey)
      const toTarget = (entry: PlaylistEntry): PlaylistTarget => ({
        type: entry.type,
        // A station goes in by its Radio Browser UUID; only stations lack an id
        id:
          entry.type === 'radio' || entry.media.id === null
            ? String(entry.media.remoteUuid)
            : entry.media.id,
      })
      // Episodes and chapters keep whether they were played
      const toMark = (entry: PlaylistEntry): MarkTarget | null => {
        if (entry.type === 'podcast' && entry.media.id !== null)
          return { kind: 'episode', id: entry.media.id }
        if (entry.type === 'chapter' && typeof entry.media.position === 'number') {
          return {
            kind: 'chapter',
            bookId: String(entry.media.bookId),
            position: entry.media.position,
          }
        }
        return null
      }
      // Marks on your own progress, so not in someone else's playlist
      const canMark = (entry: PlaylistEntry) => !playlist.value?.shared && toMark(entry) !== null
      const [markPlayed, markUnplayed] = markActions(toMark)
      // Shown as marked straight away: reloading would reshuffle a shuffled smart playlist
      const markEntries = async (items: PlaylistEntry[], played: boolean) => {
        try {
          await (played ? markPlayed : markUnplayed)!.run(items)
        } finally {
          for (const entry of items) {
            if (!toMark(entry)) continue
            entry.media.played = played
            entry.media.elapsed = null
          }
        }
      }
      const marks = [markPlayed!, markUnplayed!].map((action, i) => ({
        ...action,
        run: (items: PlaylistEntry[]) => markEntries(items, i === 0),
      }))

      // How far in a started, unfinished episode or chapter is; while it plays, live
      const elapsedOf = (entry: PlaylistEntry, index: number) => {
        const live = liveElapsed(toPlayable(entry, index))
        if (live !== null) return live
        const { elapsed, played } = entry.media
        return played === true || typeof elapsed !== 'number' ? null : elapsed
      }
      const progressOf = (entry: PlaylistEntry, index: number) => {
        const elapsed = elapsedOf(entry, index)
        const { duration } = entry.media
        if (elapsed === null || typeof duration !== 'number') return null
        return elapsed > 0 && duration > 0 ? Math.min(1, elapsed / duration) : null
      }
      const timeLeftOf = (entry: PlaylistEntry, index: number) =>
        progressOf(entry, index) !== null
          ? formatDuration(Math.max(0, (entry.media.duration as number) - elapsedOf(entry, index)!))
          : null

      registerSelection(
        selection,
        computed(() => [
          ...queueActions((entry: PlaylistEntry) =>
            toPlayable(entry, entries.value.indexOf(entry)),
          ),
          playlistAction(toTarget),
          ...(selection.items.value.some(canMark) ? marks : []),
          ...(editable.value
            ? moveActions(
                (entry: PlaylistEntry) => entries.value.indexOf(entry),
                () => entries.value.length,
                (moves) => saveOrder(applyMoves(entries.value, moves)),
              )
            : []),
          ...(playlist.value && !playlist.value.rules && !playlist.value.shared
            ? [
                {
                  id: 'remove',
                  label: t('jukebox', 'Remove from playlist'),
                  icon: markRaw(DeleteIcon),
                  danger: true,
                  run: async (items: PlaylistEntry[]) => {
                    const gone = new Set<number>()
                    try {
                      await forEachItem(items, async (entry) => {
                        await axios.delete(`/playlists/${id}/items/${entry.itemId}`)
                        gone.add(entry.itemId)
                      })
                    } finally {
                      entries.value = entries.value.filter((e) => !gone.has(e.itemId))
                    }
                  },
                },
              ]
            : []),
        ]),
      )

      // The name being typed while the rename dialog is open; null when it's closed
      const renaming = ref<string | null>(null)
      const rename = () => (renaming.value = playlist.value?.name ?? '')
      const saveName = async (): Promise<boolean> => {
        const name = renaming.value?.trim()
        if (!name) return false
        try {
          const res = await axios.put(`/playlists/${id}`, { name })
          playlist.value = res.data.playlist
          renaming.value = null
          return true
        } catch (err) {
          console.error('Failed to rename playlist:', err)
          showError(t('jukebox', 'Couldn’t rename the playlist'))
          return false
        }
      }
      const renameButtons = computed(() => [
        { label: t('jukebox', 'Cancel'), variant: 'secondary' as const },
        { label: t('jukebox', 'Rename'), variant: 'primary' as const, callback: saveName },
      ])

      const remove = async () => {
        const confirmed = await showConfirmation({
          name: t('jukebox', 'Delete playlist'),
          text: t(
            'jukebox',
            'Delete “{name}”? What’s in it stays in your library.',
            { name: playlist.value?.name ?? '' },
            { escape: false },
          ),
          labelConfirm: t('jukebox', 'Delete'),
          labelReject: t('jukebox', 'Cancel'),
          severity: 'warning',
        })
        if (!confirmed) return
        try {
          await axios.delete(`/playlists/${id}`)
          router.push('/playlists')
        } catch (err) {
          console.error('Failed to delete playlist:', err)
          showError(t('jukebox', 'Couldn’t delete the playlist'))
        }
      }

      const editingRules = ref(false)
      const sharing = ref(false)
      const saveRules = async (rules: SmartRules) => {
        try {
          await axios.put(`/playlists/${id}`, { rules })
          editingRules.value = false
          await loader.reload()
        } catch (err) {
          console.error('Failed to save smart playlist rules:', err)
          showError(t('jukebox', 'Couldn’t save the rules'))
        }
      }
      // The rules in a sentence of parts: "Songs · genre “rock” · added in the last 30 days · newest first"
      const rulesSummary = computed(() => {
        const r = playlist.value?.rules
        if (!r) return ''
        const kind = {
          track: t('jukebox', 'Songs'),
          podcast: t('jukebox', 'Podcast episodes'),
          video: t('jukebox', 'Videos'),
        }[r.type]
        const order = {
          newest: t('jukebox', 'newest first'),
          title: t('jukebox', 'by title'),
          random: t('jukebox', 'shuffled'),
        }[r.sort]
        return [
          kind,
          r.genre && t('jukebox', 'genre “{genre}”', { genre: r.genre }, { escape: false }),
          r.artist && t('jukebox', 'artist “{artist}”', { artist: r.artist }, { escape: false }),
          (r.yearFrom || r.yearTo) && [r.yearFrom ?? '…', r.yearTo ?? '…'].join('–'),
          r.addedWithinDays &&
            n('jukebox', 'from the last day', 'from the last %n days', r.addedWithinDays),
          r.unplayedOnly && t('jukebox', 'unplayed'),
          order,
          n('jukebox', 'at most %n', 'at most %n', r.limit),
        ]
          .filter(Boolean)
          .join(' · ')
      })

      const m3uUrl = `${axios.defaults.baseURL}/playlists/${id}/m3u`

      return {
        canMark,
        markEntries,
        progressOf,
        timeLeftOf,
        selection,
        entryKey,
        editable,
        dragFrom,
        dropAt,
        dragged,
        onDragStart,
        onDragOver,
        onDrop,
        endDrag,
        m3uUrl,
        editingRules,
        sharing,
        saveRules,
        rulesSummary,
        playlist,
        entries,
        resumeIndex,
        loader,
        playFrom,
        isAvailable,
        shuffleAll,
        playStateOfEntry,
        entryTitle,
        entrySubtitle,
        iconFor,
        coverFor,
        kindFor,
        move,
        removeEntry,
        rename,
        renaming,
        saveName,
        renameButtons,
        remove,
        n,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .shared-by {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
  }

  .playlist-header {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    margin-bottom: 1rem;
  }

  .muted {
    color: var(--color-text-maxcontrast);
  }

  .entries,
  .entry-list {
    padding: 0;
    margin: 0;
    list-style: none;
  }

  .entry-row {
    position: relative;
    display: flex;
    align-items: center;

    &.dragging {
      opacity: 0.4;
    }

    &.drop-before::before,
    &.drop-after::after {
      content: '';
      position: absolute;
      left: 0;
      right: 0;
      height: 2px;
      background: var(--color-primary-element);
    }

    &.drop-before::before {
      top: -1px;
    }

    &.drop-after::after {
      bottom: -1px;
    }
  }

  .entry-item {
    flex: 1;
    min-width: 0;
    // The checkbox goes on the cover's top corner, past the entry's number
    --select-box-start: 2.5rem;
    --select-box-top: 0.5625rem;
  }

  .drag-handle {
    display: flex;
    align-items: center;
    align-self: stretch;
    padding: 0 2px;
    color: var(--color-text-maxcontrast);
    cursor: grab;

    &:active {
      cursor: grabbing;
    }
  }

  .entry-number {
    min-width: 1.75rem;
    text-align: end;
    color: var(--color-text-maxcontrast);
    margin-inline-end: 0.5rem;
    font-variant-numeric: tabular-nums;
  }

  // Played entries look as they do on their podcast or book
  .entry--played {
    opacity: 0.6;
  }

  // Radio Browser stopped listing the station: it stays in the playlist but can't play
  .entry--unavailable {
    opacity: 0.6;
    cursor: default;
  }

  .played-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
  }

  .rules-summary {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    color: var(--color-text-maxcontrast);
    margin-bottom: 1rem;
  }
</style>
