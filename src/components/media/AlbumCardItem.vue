<template>
  <div class="album-card" :style="{ width }" @click="goToAlbum(album.albumArtist, album.album)">
    <img v-if="album.cover" :src="album.cover" alt="Cover" width="128" height="128" class="cover" />
    <div v-else class="cover cover--empty"><Music :size="64" /></div>
    <div class="metadata">
      <div class="title">{{ album.album || 'Untitled Album' }}</div>
      <a href="#" class="artist" @click.stop.prevent="goToArtist(album.albumArtist)">
        {{ album.albumArtist || 'Unknown Artist' }}
      </a>
      <div class="year" v-if="album.year">{{ album.year }}</div>
    </div>
  </div>
</template>

<script lang="ts">
  import { defineComponent, type PropType } from 'vue'
  import type { Album } from '@/models/media'
  import { useRouter } from 'vue-router'
  import { useGoToAlbum, useGoToArtist } from '@/utils/routing'

  import NcButton from '@nextcloud/vue/components/NcButton'
  import Music from '@icons/Music.vue'

  export default defineComponent({
    name: 'AlbumCardItem',
    props: {
      album: {
        type: Object as PropType<Album>,
        required: true,
      },
      width: {
        type: String,
        default: '128px',
      },
    },
    components: {
      Music,
      NcButton,
    },
    setup(props) {
      const goToAlbum = useGoToAlbum()
      const goToArtist = useGoToArtist()
      return { goToAlbum, goToArtist, width: props.width }
    },
  })
</script>

<style scoped lang="scss">
  .album-card {
    padding: 0.75rem;
    border-radius: var(--border-radius-element);
    display: flex;
    flex-direction: column;
    align-items: start;
    transition: background 0.15s;

    &,
    & * {
      cursor: pointer;
    }

    &:hover {
      background-color: var(--color-background-hover);
    }

    .cover {
      border-radius: 8px;
      object-fit: cover;

      // Same size as a real cover, so cards with and without one line up
      &--empty {
        width: 128px;
        height: 128px;
        display: flex;
        align-items: center;
        justify-content: center;
        background-color: var(--color-background-dark);
        color: var(--color-text-maxcontrast);
      }
    }

    .metadata {
      margin-top: 0.5rem;
      width: 100%;
      min-width: 0;

      .title {
        font-weight: bold;
        font-size: 1.1rem;
        display: -webkit-box;
        -webkit-box-orient: vertical;
        -webkit-line-clamp: 2;
        line-clamp: 2;
        overflow: hidden;
        overflow-wrap: anywhere;
      }

      .artist {
        display: block;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
      }

      .year {
        font-size: 0.85rem;
        color: var(--color-text-maxcontrast);
      }
    }
  }
</style>
