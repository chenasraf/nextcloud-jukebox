import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router'
import { generateUrl } from '@nextcloud/router'

const routes: RouteRecordRaw[] = [
  { path: '/', redirect: '/tracks' },
  { path: '/tracks', component: () => import('@/views/TracksView.vue') },
  { path: '/albums', component: () => import('@/views/AlbumsView.vue') },
  { path: '/albums/:artist/:album', component: () => import('@/views/AlbumView.vue') },
  { path: '/artists', component: () => import('@/views/ArtistsView.vue') },
  { path: '/artists/:id', component: () => import('@/views/ArtistView.vue') },
  { path: '/podcasts', component: () => import('@/views/PodcastsView.vue') },
  { path: '/podcasts/:id', component: () => import('@/views/PodcastView.vue') },
  { path: '/audiobooks', component: () => import('@/views/AudiobooksView.vue') },
  { path: '/audiobooks/:id', component: () => import('@/views/AudiobookView.vue') },
  { path: '/videos', component: () => import('@/views/VideosView.vue') },
  { path: '/videos/:id', component: () => import('@/views/VideoView.vue') },
  { path: '/genres', component: () => import('@/views/GenresView.vue') },
  { path: '/genres/:id', component: () => import('@/views/GenreView.vue') },
  { path: '/radio', component: () => import('@/views/RadioStationsView.vue') },
]

const router = createRouter({
  history: createWebHistory(generateUrl('/apps/jukebox')),
  routes,
})

export default router
