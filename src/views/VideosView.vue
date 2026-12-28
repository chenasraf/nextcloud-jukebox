<template>
  <Page placeholder="video" :loader="loader" :error-message="errorMessage">
    <template #title> Videos </template>

    <div class="video-gallery">
      <VideoGalleryItem v-for="video in videos" :key="video.id" :video="video" />
    </div>

    <EmptyLibrary v-if="!videos.length" kind="videos" />
  </Page>
</template>

<script lang="ts">
  import { t } from '@nextcloud/l10n'
  import { useLoader } from '@/composables/useLoader'
  import { defineComponent, ref } from 'vue'
  import { axios } from '@/axios'
  import { type Video } from '@/models/media'

  import VideoGalleryItem from '@/components/media/VideoGalleryItem.vue'
  import Page from '@/components/Page.vue'
  import EmptyLibrary from '@/components/EmptyLibrary.vue'

  export default defineComponent({
    name: 'VideosView',
    components: { EmptyLibrary, VideoGalleryItem, Page },
    setup() {
      const videos = ref<Video[]>([])

      const loader = useLoader(
        async () => {
          const res = await axios.get('/video')
          videos.value = res.data.videos
        },
        { label: 'videos' },
      )
      const errorMessage = t('jukebox', 'Couldn’t load your videos')

      return {
        videos,
        loader,
        errorMessage,
      }
    },
  })
</script>

<style scoped lang="scss">
  .video-gallery {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 1rem;
    padding: 1rem;
  }
</style>
