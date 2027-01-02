<template>
  <NcContent app-name="jukebox">
    <NcAppNavigation class="jukebox-navigation">
      <Teleport defer to=".jukebox-navigation">
        <PaneResizeHandle pane="navigation" />
      </Teleport>
      <template #search>
        <NcAppNavigationSearch v-model="searchValue" :label="t('jukebox', 'Search…')" />
      </template>
      <template #list>
        <template v-for="(section, si) in sections" :key="section.id">
          <NcAppNavigationCaption
            v-if="section.caption"
            :name="section.caption"
            draggable="true"
            :data-nav-section="si"
            :class="navClasses(si, -1)"
            @dragstart="startDrag({ section: si }, $event)"
            @dragover="onDragOver(si, -1, $event)"
            @drop.prevent="onDrop"
            @dragend="endDrag" />
          <!-- A section without a caption has nothing else to grab it by, so its page moves it -->
          <NcAppNavigationItem
            v-for="(item, ii) in section.items"
            :key="item.path"
            :name="item.name"
            :to="{ path: item.path }"
            :active="isSection(item.path)"
            draggable="true"
            :data-nav-section="si"
            :class="[
              navClasses(si, ii),
              { 'nav-section-start': !section.caption && !!sections[si - 1]?.caption },
            ]"
            @dragstart="
              startDrag(section.caption ? { section: si, item: ii } : { section: si }, $event)
            "
            @dragover="onDragOver(si, ii, $event)"
            @drop.prevent="onDrop"
            @dragend="endDrag">
            <template #icon>
              <component :is="item.icon" :size="20" />
            </template>
          </NcAppNavigationItem>
        </template>
      </template>
      <template #footer>
        <ul class="navigation-footer">
          <NcAppNavigationItem
            :name="t('jukebox', 'Jukebox settings')"
            @click.prevent="openSettings()">
            <template #icon><CogOutline :size="20" /></template>
          </NcAppNavigationItem>
        </ul>
      </template>
    </NcAppNavigation>
    <NcAppContent id="jukebox-main">
      <div id="jukebox-router">
        <div v-if="isRouterLoading" class="router-loading">
          <NcLoadingIcon :size="64" />
        </div>
        <router-view v-else />
      </div>
      <!-- Mini Video Player -->
      <MiniPlayer />
      <YouTubeHost />
      <SelectionBar />
      <!-- Media Player -->
      <MediaControls />
      <AddToPlaylistDialog />
      <SettingsDialog v-model:open="settingsOpen" />
      <KeyboardShortcutsDialog />
    </NcAppContent>
    <NcAppSidebar
      v-if="sidebar.open.value"
      class="jukebox-sidebar"
      :name="sidebarName"
      :subname="sidebarSubname"
      :active="sidebar.activeTab.value"
      @update:active="sidebar.tab.value = $event"
      @close="sidebar.open.value = false">
      <Teleport defer to=".jukebox-sidebar">
        <PaneResizeHandle pane="sidebar" />
      </Teleport>
      <NcAppSidebarTab id="info" :name="t('jukebox', 'Info')" :order="0">
        <template #icon><InformationOutline :size="20" /></template>
        <InfoPanel />
      </NcAppSidebarTab>
      <NcAppSidebarTab id="queue" :name="t('jukebox', 'Queue')" :order="1">
        <template #icon><PlaylistMusic :size="20" /></template>
        <QueuePanel />
      </NcAppSidebarTab>
      <NcAppSidebarTab
        v-if="sidebar.hasLyrics.value && playback.currentMedia.value"
        id="lyrics"
        :name="t('jukebox', 'Lyrics')"
        :order="2">
        <template #icon><TextBoxOutline :size="20" /></template>
        <LyricsPanel :track-id="playback.currentMedia.value.id as number" />
      </NcAppSidebarTab>
    </NcAppSidebar>
  </NcContent>
</template>

<script lang="ts">
  import {
    defineComponent,
    computed,
    markRaw,
    ref,
    watch,
    onBeforeUnmount,
    onBeforeMount,
    type Component,
  } from 'vue'
  import { useRouter, useRoute } from 'vue-router'
  import { t } from '@nextcloud/l10n'

  import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
  import NcAppNavigationCaption from '@nextcloud/vue/components/NcAppNavigationCaption'
  import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
  import NcAppNavigationSearch from '@nextcloud/vue/components/NcAppNavigationSearch'
  import NcAppContent from '@nextcloud/vue/components/NcAppContent'
  import NcContent from '@nextcloud/vue/components/NcContent'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import NcAppSidebar from '@nextcloud/vue/components/NcAppSidebar'
  import NcAppSidebarTab from '@nextcloud/vue/components/NcAppSidebarTab'
  import QueuePanel from '@/components/media/QueuePanel.vue'
  import InfoPanel from '@/components/media/InfoPanel.vue'
  import AddToPlaylistDialog from '@/components/media/AddToPlaylistDialog.vue'
  import SettingsDialog from '@/components/SettingsDialog.vue'
  import { useSettingsDialog } from '@/composables/useSettingsDialog'
  import CogOutline from '@icons/CogOutline.vue'
  import KeyboardShortcutsDialog from '@/components/KeyboardShortcutsDialog.vue'
  import PaneResizeHandle from '@/components/PaneResizeHandle.vue'
  import { useKeyboardShortcuts } from '@/composables/useKeyboardShortcuts'
  import InformationOutline from '@icons/InformationOutline.vue'
  import LyricsPanel from '@/components/media/LyricsPanel.vue'
  import TextBoxOutline from '@icons/TextBoxOutline.vue'
  import { useSidebar } from '@/composables/useSidebar'
  import { useRadioNowPlaying } from '@/composables/useRadioNowPlaying'
  import { useNavigationOrder } from '@/composables/useNavigationOrder'

  import MediaControls from '@/components/media/MediaControls.vue'
  import SelectionBar from '@/components/SelectionBar.vue'
  import MiniPlayer from '@/components/media/MiniPlayer.vue'
  import YouTubeHost from '@/components/media/YouTubeHost.vue'
  import { type Track } from '@/models/media'

  import SkipPrevious from '@icons/SkipPrevious.vue'
  import SkipNext from '@icons/SkipNext.vue'
  import Play from '@icons/Play.vue'
  import Pause from '@icons/Pause.vue'
  import Music from '@icons/Music.vue'
  import Album from '@icons/Album.vue'
  import AccountMusic from '@icons/AccountMusic.vue'
  import Podcast from '@icons/Podcast.vue'
  import Book from '@icons/Book.vue'
  import Filmstrip from '@icons/Filmstrip.vue'
  import Youtube from '@icons/Youtube.vue'
  import Tag from '@icons/Tag.vue'
  import PlaylistMusic from '@icons/PlaylistMusic.vue'
  import PlaylistPlay from '@icons/PlaylistPlay.vue'
  import RadioTower from '@icons/RadioTower.vue'

  import playback from '@/composables/usePlayback'

  export default defineComponent({
    name: 'App',
    components: {
      NcContent,
      NcAppContent,
      NcAppNavigation,
      NcAppNavigationCaption,
      NcAppNavigationItem,
      NcAppNavigationSearch,
      NcLoadingIcon,
      NcAppSidebar,
      NcAppSidebarTab,
      QueuePanel,
      InfoPanel,
      AddToPlaylistDialog,
      SettingsDialog,
      CogOutline,
      KeyboardShortcutsDialog,
      PaneResizeHandle,
      InformationOutline,
      LyricsPanel,
      TextBoxOutline,
      NcButton,
      MediaControls,
      SelectionBar,
      MiniPlayer,
      YouTubeHost,
      SkipPrevious,
      SkipNext,
      Play,
      Pause,
      Music,
      Album,
      AccountMusic,
      PlaylistMusic,
      Podcast,
      Book,
      Filmstrip,
      Tag,
      RadioTower,
    },
    provide() {
      return {
        'NcContent:setHasAppNavigation': () => true,
      }
    },
    setup() {
      const router = useRouter()
      const route = useRoute()
      const isRouterLoading = ref(true)
      const { isOpen: settingsOpen, openSettings } = useSettingsDialog()

      // Typing searches everything: the results page follows the field, from two characters
      const searchValue = ref(typeof route.query.q === 'string' ? route.query.q : '')
      let searchTimer: number | undefined
      watch(searchValue, (value) => {
        window.clearTimeout(searchTimer)
        searchTimer = window.setTimeout(() => {
          const q = value.trim()
          if (q.length >= 2) {
            // The first search pushes, so Back returns to the page you searched from
            const to = { path: '/search', query: { q } }
            if (route.path === '/search') router.replace(to)
            else router.push(to)
          } else if (q === '' && route.path === '/search') {
            router.back()
          }
        }, 300)
      })
      watch(
        () => route.query.q,
        (q) => {
          if (route.path === '/search' && typeof q === 'string' && q !== searchValue.value.trim()) {
            searchValue.value = q
          }
        },
      )

      // A section is active on its own page and on the detail pages that name it as
      // their parent; a bare prefix match would also catch e.g. /albumsfoo
      const isSection = (root: string) =>
        route.path === root || route.meta.parent === root || route.path.startsWith(`${root}/`)

      const item = (name: string, path: string, icon: Component) => ({
        id: path.slice(1),
        name,
        path,
        icon: markRaw(icon),
      })
      /** A page of its own at the navigation's root: a section with no caption */
      const root = (page: ReturnType<typeof item>) => ({ id: page.id, caption: '', items: [page] })
      const navigation = useNavigationOrder([
        // Playlists hold any kind of media, so they sit above the sections for each kind
        root(item(t('jukebox', 'Playlists'), '/playlists', PlaylistPlay)),
        {
          id: 'music',
          caption: t('jukebox', 'Music'),
          items: [
            item(t('jukebox', 'Tracks'), '/tracks', Music),
            item(t('jukebox', 'Albums'), '/albums', Album),
            item(t('jukebox', 'Artists'), '/artists', AccountMusic),
            item(t('jukebox', 'Genres'), '/genres', Tag),
          ],
        },
        {
          id: 'videos',
          caption: t('jukebox', 'Videos'),
          items: [
            item(t('jukebox', 'Videos'), '/videos', Filmstrip),
            item(t('jukebox', 'YouTube'), '/youtube', Youtube),
          ],
        },
        root(item(t('jukebox', 'Podcasts'), '/podcasts', Podcast)),
        root(item(t('jukebox', 'Audiobooks'), '/audiobooks', Book)),
        root(item(t('jukebox', 'Radio'), '/radio', RadioTower)),
      ])
      const sections = navigation.sections

      // Sections move as a whole; a page moves only within its own section
      type Drag = { section: number; item?: number }
      const drag = ref<Drag | null>(null)
      /** The gap the dragged entry would land in: among sections, or among its section's pages */
      const dropAt = ref<number | null>(null)

      const startDrag = (from: Drag, event: DragEvent) => {
        drag.value = from
        if (!event.dataTransfer) return
        event.dataTransfer.effectAllowed = 'move'
        // Drop the link's own address, so the page can't be dropped elsewhere as a URL;
        // Firefox starts no drag without some data
        event.dataTransfer.clearData()
        event.dataTransfer.setData('text/plain', '')
        event.dataTransfer.setDragImage(event.currentTarget as HTMLElement, 16, 16)
      }
      const onDragOver = (si: number, ii: number, event: DragEvent) => {
        const from = drag.value
        if (!from) return
        const target = event.currentTarget as HTMLElement
        let box: { top: number; bottom: number }
        let index: number
        if (from.item === undefined) {
          // A section lands above or below the whole section under the pointer
          const rows = target.parentElement!.querySelectorAll(`[data-nav-section="${si}"]`)
          box = {
            top: rows[0]!.getBoundingClientRect().top,
            bottom: rows[rows.length - 1]!.getBoundingClientRect().bottom,
          }
          index = si
        } else {
          if (from.section !== si || ii < 0) return
          box = target.getBoundingClientRect()
          index = ii
        }
        event.preventDefault()
        if (event.dataTransfer) event.dataTransfer.dropEffect = 'move'
        const gap = event.clientY < (box.top + box.bottom) / 2 ? index : index + 1
        const origin = from.item ?? from.section
        // The gaps on either side of the dragged entry leave it where it is
        dropAt.value = gap === origin || gap === origin + 1 ? null : gap
      }
      const endDrag = () => {
        drag.value = null
        dropAt.value = null
      }
      const onDrop = () => {
        const from = drag.value
        const gap = dropAt.value
        endDrag()
        if (!from || gap === null) return
        if (from.item === undefined) navigation.moveSection(from.section, gap)
        else navigation.moveItem(from.section, from.item, gap)
      }

      /** Classes for a section's caption (`ii` -1) or one of its pages, showing the drag */
      const navClasses = (si: number, ii: number) => {
        const from = drag.value
        const gap = dropAt.value
        const section = sections.value[si]!
        const first = section.caption ? -1 : 0
        const last = section.items.length - 1
        const classes = {
          'nav-dragging': from?.section === si && (from.item === undefined || from.item === ii),
          'nav-drop-before': false,
          'nav-drop-after': false,
        }
        if (!from || gap === null) return classes
        if (from.item === undefined) {
          classes['nav-drop-before'] = gap === si && ii === first
          classes['nav-drop-after'] = gap === sections.value.length && si === gap - 1 && ii === last
        } else if (from.section === si && ii >= 0) {
          classes['nav-drop-before'] = gap === ii
          classes['nav-drop-after'] = gap === last + 1 && ii === last
        }
        return classes
      }

      router.beforeEach(() => {
        isRouterLoading.value = true
      })
      router.afterEach(() => {
        isRouterLoading.value = false
      })

      const handleBeforeUnload = () => {
        if (playback.currentMedia.value && !playback.audio.paused) {
          playback.trackAction(playback.currentMedia.value, 'pause')
        }
      }

      onBeforeMount(() => {
        window.addEventListener('beforeunload', handleBeforeUnload)
      })

      onBeforeUnmount(() => {
        window.removeEventListener('beforeunload', handleBeforeUnload)
      })

      // Play pressed on a local video put back from an earlier visit: it plays on its page
      watch(playback.externalPlayRequests, () => {
        const media = playback.currentMedia.value
        if (media?.type === 'video') router.push(`/videos/${media.id}`)
      })

      const sidebar = useSidebar()
      useKeyboardShortcuts()
      // The sidebar is about what's playing, so its header names it
      const sidebarName = computed(() => {
        const media = playback.currentMedia.value
        const title = media?.title ?? media?.name
        return typeof title === 'string' && title ? title : t('jukebox', 'Nothing playing')
      })
      const radio = useRadioNowPlaying()
      const sidebarSubname = computed(() => {
        const media = playback.currentMedia.value
        if (media?.type === 'radio') return radio.title.value ?? ''
        const by = media?.artist ?? media?.author
        return typeof by === 'string' ? by : ''
      })

      return {
        sidebar,
        sidebarName,
        sidebarSubname,
        playback,
        searchValue,
        isRouterLoading,
        isSection,
        sections,
        startDrag,
        onDragOver,
        onDrop,
        endDrag,
        navClasses,
        settingsOpen,
        openSettings,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .navigation-footer {
    padding: var(--app-navigation-padding, 8px);
  }

  // A root page right after a captioned section keeps the gap a caption would
  // give it, so it doesn't read as part of that section
  .nav-section-start {
    margin-top: calc(var(--default-clickable-area) / 2);
  }

  .nav-dragging {
    opacity: 0.4;
  }

  .nav-drop-before,
  .nav-drop-after {
    position: relative;
  }

  .nav-drop-before::before,
  .nav-drop-after::after {
    content: '';
    position: absolute;
    inset-inline: 0;
    height: 2px;
    background: var(--color-primary-element);
    z-index: 1;
  }

  .nav-drop-before::before {
    top: -1px;
  }

  .nav-drop-after::after {
    bottom: -1px;
  }

  #jukebox-main {
    display: flex;
    flex-direction: column;
    // The content area, not the window: it sits below Nextcloud's header, and
    // the window's height would push the player bar off the bottom
    height: 100%;
    overflow: hidden;
  }

  // A width the listener dragged the navigation to, where it sits beside the
  // page; hidden, it slides out by that same width
  @media (width >= 1024px) {
    .app-navigation.jukebox-navigation {
      width: var(--jukebox-navigation-width, 300px);

      &.app-navigation--closed {
        margin-inline-start: calc(
          -1 * min(var(--jukebox-navigation-width, 300px), var(--app-navigation-max-width))
        );
      }
    }
  }

  // A width the listener dragged the sidebar to, above phone width
  @media (min-width: 513px) {
    #app-sidebar-vue.jukebox-sidebar {
      --app-sidebar-width: var(--jukebox-sidebar-width, clamp(300px, 27vw, 500px));
    }
  }

  // On a phone the sidebar covers the page; it stops above the player bar
  // (its height is published by MediaControls) so the controls stay usable
  @media (max-width: 512px) {
    #app-sidebar-vue.jukebox-sidebar {
      bottom: var(--jukebox-player-height, 160px);
      height: auto;
    }
  }

  // Pages bring their own padding, so their title bar can start at the very top
  #jukebox-router {
    flex: 1;
    overflow-y: auto;
  }

  .jukebox-player {
    flex-shrink: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 0.5rem;
    border-top: 1px solid var(--color-border);
    background: var(--color-background-light);
    z-index: 1;

    .controls {
      display: flex;
      gap: 1rem;
      align-items: center;

      button {
        border-radius: 50%;
        height: var(--button-size) !important;
        width: var(--button-size) !important;
        display: flex;
        align-items: center;
        justify-content: center;
      }

      .play-button {
        --button-size: 3.5rem;

        font-size: 1.25rem;
      }
    }
  }

  .seekbar-row {
    display: flex;
    align-items: center;
    width: 100%;
    padding: 0 1rem;
    gap: 0.5rem;
  }

  .seekbar {
    flex: 1;
  }

  .time {
    font-size: 0.85rem;
    width: 3rem;
    text-align: center;
    color: var(--color-text-light);
  }

  .router-loading {
    display: flex;
    align-items: center;
    justify-content: center;
    height: 100%;
  }
</style>
