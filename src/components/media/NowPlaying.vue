<template>
  <div class="now-playing" :class="{ 'now-playing--empty': !media }">
    <template v-if="media">
      <button
        type="button"
        class="now-cover"
        :aria-label="t('jukebox', 'Details about {title}', { title }, { escape: false })"
        :title="t('jukebox', 'Details')"
        @click="openInfo">
        <img v-if="cover && !coverFailed" :src="cover" alt="" @error="coverFailed = true" />
        <component :is="fallbackIcon" v-else :size="28" />
      </button>
      <div class="now-text">
        <button type="button" class="now-title" :title="title" @click="openInfo">{{
          title
        }}</button>
        <div
          v-if="secondLine.length"
          class="now-second"
          :title="secondLine.map((p) => p.text).join(' · ')">
          <template v-for="(part, index) in secondLine" :key="index">
            <span v-if="index > 0" aria-hidden="true"> · </span>
            <router-link v-if="part.to" :to="part.to">{{ part.text }}</router-link>
            <span v-else>{{ part.text }}</span>
          </template>
        </div>
      </div>
    </template>
    <span v-else class="now-nothing">{{ t('jukebox', 'Nothing playing') }}</span>
  </div>
</template>

<script lang="ts">
  import { computed, defineComponent, markRaw, ref, watch, type Component } from 'vue'
  import { t } from '@nextcloud/l10n'
  import { axios } from '@/axios'
  import playback from '@/composables/usePlayback'
  import { useRadioNowPlaying } from '@/composables/useRadioNowPlaying'
  import { useSidebar } from '@/composables/useSidebar'
  import { getAlbumPath, getArtistPath } from '@/utils/routing'
  import BookOpenVariant from '@icons/BookOpenVariant.vue'
  import Filmstrip from '@icons/Filmstrip.vue'
  import Youtube from '@icons/Youtube.vue'
  import Music from '@icons/Music.vue'
  import Podcast from '@icons/Podcast.vue'
  import RadioTower from '@icons/RadioTower.vue'

  interface Part {
    text: string
    to?: string
  }

  const text = (value: unknown): string | null =>
    typeof value === 'string' && value.trim() !== '' ? value.trim() : null

  const ICONS: Record<string, Component> = {
    track: markRaw(Music),
    podcast: markRaw(Podcast),
    audiobook: markRaw(BookOpenVariant),
    radio: markRaw(RadioTower),
    video: markRaw(Filmstrip),
    youtube: markRaw(Youtube),
  }

  export default defineComponent({
    name: 'NowPlaying',
    setup() {
      const media = playback.currentMedia
      const radio = useRadioNowPlaying()
      const sidebar = useSidebar()

      const coverFailed = ref(false)
      watch(media, () => (coverFailed.value = false))

      const cover = computed(() => {
        const item = media.value
        if (!item) return null
        switch (item.type) {
          case 'track':
            return text(item.albumArt)
          case 'podcast':
            return text(item.image)
          case 'audiobook':
            // A book without a cover answers 404, and the icon shows instead
            return `${axios.defaults.baseURL}/audiobooks/${item.bookId}/cover`
          case 'radio':
            return text(item.favicon)
          case 'video':
          case 'youtube':
            return text(item.thumbnail)
        }
        return null
      })

      const title = computed(() => {
        const item = media.value
        if (!item) return ''
        return text(item.title) ?? text(item.name) ?? t('jukebox', 'Untitled')
      })

      // Someone else's song, from a shared playlist: its artist and album are
      // in their library, not yours
      const secondLine = computed<Part[]>(() =>
        media.value?.shared
          ? ownSecondLine.value.map((part) => ({ text: part.text }))
          : ownSecondLine.value,
      )
      const ownSecondLine = computed<Part[]>(() => {
        const item = media.value
        if (!item) return []
        if (item.type === 'track') {
          const artist = text(item.artist)
          const albumArtist = text(item.albumArtist) ?? artist
          const album = text(item.album)
          const parts: Part[] = []
          if (artist && albumArtist) parts.push({ text: artist, to: getArtistPath(albumArtist) })
          if (album && albumArtist)
            parts.push({ text: album, to: getAlbumPath(albumArtist, album) })
          return parts
        }
        if (item.type === 'podcast') {
          const podcast = text(item.podcast_title)
          const id = item.subscription_id
          return podcast ? [{ text: podcast, to: id ? `/podcasts/${id}` : undefined }] : []
        }
        if (item.type === 'audiobook') {
          const author = text(item.artist)
          return author ? [{ text: author, to: `/audiobooks/${item.bookId}` }] : []
        }
        if (item.type === 'radio') {
          if (playback.reconnecting.value) return [{ text: t('jukebox', 'Reconnecting…') }]
          const song = radio.title.value ?? text(item.country)
          return song ? [{ text: song }] : []
        }
        if (item.type === 'youtube') {
          const channel = text(item.channelName)
          return channel ? [{ text: channel, to: `/youtube/${item.id}` }] : []
        }
        if (item.type === 'video') {
          return typeof item.year === 'number' && item.year > 0 ? [{ text: String(item.year) }] : []
        }
        return []
      })

      const fallbackIcon = computed(() => ICONS[media.value?.type ?? ''] ?? ICONS.track)

      const openInfo = () => {
        if (!sidebar.isShowing('info')) sidebar.toggle('info')
      }

      // The browser tab says what's playing, so it's findable among other tabs
      const pageTitle = document.title
      watch(
        [title, secondLine],
        () => {
          document.title = media.value
            ? [title.value, secondLine.value[0]?.text].filter(Boolean).join(' · ') +
              ' – ' +
              pageTitle
            : pageTitle
        },
        { immediate: true },
      )

      return { media, cover, coverFailed, title, secondLine, fallbackIcon, openInfo, t }
    },
  })
</script>

<style scoped lang="scss">
  .now-playing {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
  }

  .now-cover {
    all: unset;
    flex-shrink: 0;
    width: 48px;
    height: 48px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: var(--border-radius-large);
    background: var(--color-background-dark);
    color: var(--color-text-maxcontrast);
    overflow: hidden;
    cursor: pointer;

    img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }

    &:focus-visible {
      outline: 2px solid var(--color-primary-element);
    }
  }

  .now-text {
    display: flex;
    flex-direction: column;
    min-width: 0;
  }

  .now-title,
  .now-second {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .now-title {
    all: unset;
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-weight: bold;
    cursor: pointer;

    &:hover {
      text-decoration: underline;
    }

    &:focus-visible {
      outline: 2px solid var(--color-primary-element);
    }
  }

  .now-second {
    color: var(--color-text-maxcontrast);
    font-size: 0.9em;

    a:hover {
      text-decoration: underline;
      color: var(--color-main-text);
    }
  }

  .now-nothing {
    color: var(--color-text-maxcontrast);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  // The player bar is a container. Sharing one row with the controls, the block
  // gives up the second line, then the title, as it narrows; on a phone it has a
  // row to itself and shows both again
  @container jukebox-player (min-width: 513px) and (max-width: 720px) {
    .now-second {
      display: none;
    }
  }

  @container jukebox-player (min-width: 513px) and (max-width: 520px) {
    .now-text,
    .now-nothing {
      display: none;
    }
  }

  @container jukebox-player (max-width: 520px) {
    .now-cover {
      width: 40px;
      height: 40px;
    }
  }
</style>
