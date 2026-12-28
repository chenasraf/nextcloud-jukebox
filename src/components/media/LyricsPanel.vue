<template>
  <aside class="lyrics-panel" :aria-label="t('jukebox', 'Lyrics')">
    <header class="lyrics-header">
      <h3>{{ t('jukebox', 'Lyrics') }}</h3>
      <NcButton
        variant="tertiary"
        :aria-label="t('jukebox', 'Close lyrics')"
        @click="$emit('close')">
        <template #icon><Close :size="20" /></template>
      </NcButton>
    </header>

    <div ref="body" class="lyrics-body">
      <NcLoadingIcon v-if="loading" :size="32" />
      <p v-else-if="failed" class="lyrics-empty">{{ t('jukebox', 'Couldn’t load the lyrics') }}</p>
      <div v-else-if="!lyrics" class="lyrics-empty">
        <p>{{ t('jukebox', 'No lyrics for this song.') }}</p>
        <p class="hint">
          {{
            t(
              'jukebox',
              'Lyrics come from the song’s tags, or from a .lrc file of the same name next to it.',
            )
          }}
        </p>
      </div>
      <ol v-else-if="lyrics.synced" class="lyrics-lines synced">
        <li
          v-for="(line, index) in lyrics.lines"
          :key="index"
          :class="{ current: index === currentLine, past: index < currentLine }"
          :data-index="index">
          <button type="button" @click="seekTo(line.time)">{{ line.text || '♪' }}</button>
        </li>
      </ol>
      <div v-else class="lyrics-lines">
        <p v-for="(line, index) in lyrics.lines" :key="index" :class="{ gap: !line.text }">
          {{ line.text }}
        </p>
      </div>
    </div>
  </aside>
</template>

<script lang="ts">
  import { computed, defineComponent, nextTick, ref, watch } from 'vue'
  import { t } from '@nextcloud/l10n'
  import { axios } from '@/axios'
  import playback from '@/composables/usePlayback'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import Close from '@icons/Close.vue'

  interface Lyrics {
    source: 'file' | 'embedded'
    synced: boolean
    lines: { time: number | null; text: string }[]
  }

  // Lyrics rarely change while the page is open; one fetch per song is enough
  const cache = new Map<string, Lyrics | null>()

  export default defineComponent({
    name: 'LyricsPanel',
    components: { NcButton, NcLoadingIcon, Close },
    props: {
      trackId: { type: [Number, String], required: true },
    },
    emits: ['close'],
    setup(props) {
      const lyrics = ref<Lyrics | null>(null)
      const loading = ref(false)
      const failed = ref(false)
      const body = ref<HTMLElement | null>(null)

      const load = async (id: string) => {
        failed.value = false
        if (cache.has(id)) {
          lyrics.value = cache.get(id) ?? null
          return
        }
        loading.value = true
        lyrics.value = null
        try {
          const res = await axios.get(`/music/tracks/${id}/lyrics`)
          cache.set(id, res.data.lyrics)
          if (String(props.trackId) === id) lyrics.value = res.data.lyrics
        } catch (err) {
          console.error('Failed to load lyrics:', err)
          failed.value = true
        } finally {
          loading.value = false
        }
      }
      watch(
        () => String(props.trackId),
        (id) => {
          load(id)
          body.value?.scrollTo({ top: 0 })
        },
        { immediate: true },
      )

      /** The last line that has started */
      const currentLine = computed(() => {
        if (!lyrics.value?.synced) return -1
        const now = playback.currentTime.value * 1000
        let index = -1
        lyrics.value.lines.forEach((line, i) => {
          if ((line.time ?? Infinity) <= now) index = i
        })
        return index
      })

      watch(currentLine, async (index) => {
        if (index < 0) return
        await nextTick()
        body.value
          ?.querySelector(`[data-index="${index}"]`)
          ?.scrollIntoView({ block: 'center', behavior: 'smooth' })
      })

      const seekTo = (time: number | null) => {
        if (time !== null) playback.setSeek(time / 1000)
      }

      return { lyrics, loading, failed, body, currentLine, seekTo, t }
    },
  })
</script>

<style scoped lang="scss">
  .lyrics-panel {
    position: absolute;
    right: 1rem;
    bottom: calc(100% + 0.5rem);
    width: min(26rem, calc(100vw - 2rem));
    max-height: min(32rem, 60vh);
    display: flex;
    flex-direction: column;
    background: var(--color-main-background);
    border: 1px solid var(--color-border);
    border-radius: var(--border-radius-large);
    box-shadow: 0 0 10px var(--color-box-shadow);
  }

  .lyrics-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0.25rem 0.25rem 0.25rem 1rem;
    border-bottom: 1px solid var(--color-border);

    h3 {
      margin: 0;
      font-size: 1.1em;
    }
  }

  .lyrics-body {
    overflow-y: auto;
    padding: 1rem;
  }

  .lyrics-empty {
    text-align: center;
    color: var(--color-text-maxcontrast);

    .hint {
      font-size: 0.9em;
      margin-top: 0.5rem;
    }
  }

  .lyrics-lines {
    list-style: none;
    margin: 0;
    padding: 0;
    line-height: 1.6;

    p {
      margin: 0;
    }

    .gap {
      height: 1em;
    }

    &.synced li button {
      all: unset;
      display: block;
      width: 100%;
      padding: 0.15rem 0.25rem;
      border-radius: var(--border-radius-element);
      color: var(--color-text-maxcontrast);
      cursor: pointer;
      transition: color 0.2s;

      &:hover {
        background: var(--color-background-hover);
      }

      &:focus-visible {
        outline: 2px solid var(--color-primary-element);
      }
    }

    &.synced li.past button {
      color: var(--color-main-text);
      opacity: 0.7;
    }

    &.synced li.current button {
      color: var(--color-main-text);
      font-weight: bold;
      opacity: 1;
    }
  }
</style>
