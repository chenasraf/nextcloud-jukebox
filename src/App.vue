<template>
  <NcContent app-name="jukebox">
    <NcAppNavigation>
      <template #search>
        <NcAppNavigationSearch v-model="searchValue" :label="t('jukebox', 'Search…')" />
      </template>
      <template #list>
        <template v-for="section in sections" :key="section.caption">
          <NcAppNavigationCaption :name="section.caption" />
          <NcAppNavigationItem
            v-for="item in section.items"
            :key="item.path"
            :name="item.name"
            :to="{ path: item.path }"
            :active="isSection(item.path)">
            <template #icon>
              <component :is="item.icon" :size="20" />
            </template>
          </NcAppNavigationItem>
        </template>
      </template>
      <template #footer> <!-- Add footer controls if needed --> </template>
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
      <!-- Media Player -->
      <MediaControls />
    </NcAppContent>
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

  import MediaControls from '@/components/media/MediaControls.vue'
  import MiniPlayer from '@/components/media/MiniPlayer.vue'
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
  import Tag from '@icons/Tag.vue'
  import PlaylistMusic from '@icons/PlaylistMusic.vue'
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
      NcButton,
      MediaControls,
      MiniPlayer,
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

      // A section is active on its own page and on the detail pages that name it as
      // their parent; a bare prefix match would also catch e.g. /albumsfoo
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

      const isSection = (root: string) =>
        route.path === root || route.meta.parent === root || route.path.startsWith(`${root}/`)

      const item = (name: string, path: string, icon: Component) => ({
        name,
        path,
        icon: markRaw(icon),
      })
      const sections = [
        {
          caption: t('jukebox', 'Music'),
          items: [
            item(t('jukebox', 'Tracks'), '/tracks', Music),
            item(t('jukebox', 'Albums'), '/albums', Album),
            item(t('jukebox', 'Artists'), '/artists', AccountMusic),
            item(t('jukebox', 'Genres'), '/genres', Tag),
          ],
        },
        {
          caption: t('jukebox', 'Videos'),
          items: [item(t('jukebox', 'Videos'), '/videos', Filmstrip)],
        },
        {
          caption: t('jukebox', 'More'),
          items: [
            item(t('jukebox', 'Podcasts'), '/podcasts', Podcast),
            item(t('jukebox', 'Audiobooks'), '/audiobooks', Book),
            item(t('jukebox', 'Radio'), '/radio', RadioTower),
          ],
        },
      ]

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

      return {
        searchValue,
        isRouterLoading,
        isSection,
        sections,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  #jukebox-main {
    display: flex;
    flex-direction: column;
    height: 100vh;
    overflow: hidden;
  }

  #jukebox-router {
    flex: 1;
    overflow-y: auto;
    padding: 1rem;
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
    height: 160px;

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
