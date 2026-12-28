<template>
  <Page placeholder="video" :loader="loader" :error-message="errorMessage">
    <template #title>{{ t('jukebox', 'YouTube') }}</template>

    <form class="add-form" @submit.prevent="add">
      <NcTextField
        v-model="link"
        class="add-form__field"
        :label="t('jukebox', 'YouTube link')"
        :placeholder="t('jukebox', 'https://www.youtube.com/watch?v=…')"
        :disabled="adding"
        :error="!!addError"
        :helper-text="addError" />
      <NcButton type="submit" variant="primary" :disabled="adding || !link.trim()">
        <template #icon>
          <NcLoadingIcon v-if="adding" :size="20" />
          <Plus v-else :size="20" />
        </template>
        {{ t('jukebox', 'Add video') }}
      </NcButton>
    </form>

    <template v-if="inProgress.length">
      <h4>{{ t('jukebox', 'Continue watching') }}</h4>
      <div class="video-gallery">
        <YouTubeVideoItem
          v-for="video in inProgress"
          :key="'continue-' + video.id"
          :video="video"
          @remove="remove" />
      </div>
      <h4>{{ t('jukebox', 'All videos') }}</h4>
    </template>

    <div class="video-gallery">
      <YouTubeVideoItem v-for="video in videos" :key="video.id" :video="video" @remove="remove" />
    </div>

    <NcEmptyContent
      v-if="!videos.length"
      :name="t('jukebox', 'No YouTube videos yet')"
      :description="
        t(
          'jukebox',
          'Paste a YouTube link above to add a video. It plays here, in YouTube’s own player.',
        )
      ">
      <template #icon><Youtube /></template>
    </NcEmptyContent>
  </Page>
</template>

<script lang="ts">
  import { computed, defineComponent, ref } from 'vue'
  import { t } from '@nextcloud/l10n'
  import { showError, showSuccess } from '@nextcloud/dialogs'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcTextField from '@nextcloud/vue/components/NcTextField'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
  import Plus from '@icons/Plus.vue'
  import Youtube from '@icons/Youtube.vue'
  import { axios } from '@/axios'
  import { useLoader } from '@/composables/useLoader'
  import playback from '@/composables/usePlayback'
  import Page from '@/components/Page.vue'
  import YouTubeVideoItem from '@/components/media/YouTubeVideoItem.vue'
  import type { YouTubeVideo } from '@/models/media'

  export default defineComponent({
    name: 'YouTubeView',
    components: {
      Page,
      NcButton,
      NcTextField,
      NcLoadingIcon,
      NcEmptyContent,
      Plus,
      Youtube,
      YouTubeVideoItem,
    },
    setup() {
      const videos = ref<YouTubeVideo[]>([])
      const loader = useLoader(
        async () => {
          const res = await axios.get('/youtube')
          videos.value = res.data.videos
        },
        { label: 'YouTube videos' },
      )

      const link = ref('')
      const adding = ref(false)
      const addError = ref('')
      const add = async () => {
        const url = link.value.trim()
        if (!url) return
        adding.value = true
        addError.value = ''
        try {
          const res = await axios.post('/youtube', { url })
          const video: YouTubeVideo = res.data
          if (!videos.value.some((v) => v.id === video.id)) videos.value.unshift(video)
          link.value = ''
          showSuccess(
            t(
              'jukebox',
              'Added “{title}”',
              { title: video.title ?? video.videoId },
              { escape: false },
            ),
          )
        } catch (err) {
          const response = (err as { response?: { status?: number; data?: { message?: string } } })
            .response
          addError.value =
            response?.status === 400 && response.data?.message
              ? response.data.message
              : t('jukebox', 'Couldn’t add the video')
        } finally {
          adding.value = false
        }
      }

      const remove = async (video: YouTubeVideo) => {
        try {
          await axios.delete(`/youtube/${video.id}`)
          videos.value = videos.value.filter((v) => v.id !== video.id)
          const index = playback.queue.value.findIndex(
            (item) => item.type === 'youtube' && item.id === video.id,
          )
          if (index !== -1 && index !== playback.currentIndex.value) playback.removeAt(index)
        } catch {
          showError(t('jukebox', 'Couldn’t remove the video'))
        }
      }

      // Started and not finished, the most recently watched first
      const inProgress = computed(() =>
        videos.value
          .filter((v) => (v.position ?? 0) > 0)
          .sort((a, b) => (b.watchedAt ?? 0) - (a.watchedAt ?? 0))
          .slice(0, 12),
      )

      return {
        t,
        videos,
        loader,
        errorMessage: t('jukebox', 'Couldn’t load your YouTube videos'),
        link,
        adding,
        addError,
        add,
        remove,
        inProgress,
      }
    },
  })
</script>

<style scoped lang="scss">
  .add-form {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    gap: 0.5rem;
    padding: 0 1rem;
    max-width: 48rem;

    .add-form__field {
      flex: 1 1 20rem;
    }

    // Lines the button up with the field, not its helper text
    > .button-vue {
      flex-shrink: 0;
      margin-top: 6px;
    }
  }

  h4 {
    margin: 1rem 1rem 0;
  }

  .video-gallery {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
    gap: 0.5rem;
    padding: 0.5rem;
  }
</style>
