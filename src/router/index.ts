import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router'
import { generateUrl } from '@nextcloud/router'

declare module 'vue-router' {
  interface RouteMeta {
    /**
     * The sidebar section a detail page belongs to. Its title bar gets a back
     * button, and the section stays highlighted in the sidebar.
     */
    parent?: string
  }
}

const routes: RouteRecordRaw[] = [
  { path: '/', redirect: '/tracks' },
  { path: '/tracks', component: () => import('@/views/TracksView.vue') },
  { path: '/albums', component: () => import('@/views/AlbumsView.vue') },
  {
    path: '/albums/:artist/:album',
    component: () => import('@/views/AlbumView.vue'),
    meta: { parent: '/albums' },
  },
  { path: '/artists', component: () => import('@/views/ArtistsView.vue') },
  {
    path: '/artists/:id',
    component: () => import('@/views/ArtistView.vue'),
    meta: { parent: '/artists' },
  },
  { path: '/podcasts', component: () => import('@/views/PodcastsView.vue') },
  {
    path: '/podcasts/:id',
    component: () => import('@/views/PodcastView.vue'),
    meta: { parent: '/podcasts' },
  },
  { path: '/audiobooks', component: () => import('@/views/AudiobooksView.vue') },
  {
    path: '/audiobooks/:id',
    component: () => import('@/views/AudiobookView.vue'),
    meta: { parent: '/audiobooks' },
  },
  { path: '/videos', component: () => import('@/views/VideosView.vue') },
  {
    path: '/videos/series/:slug',
    component: () => import('@/views/SeriesView.vue'),
    meta: { parent: '/videos' },
  },
  {
    path: '/videos/:id',
    component: () => import('@/views/VideoView.vue'),
    meta: { parent: '/videos' },
  },
  { path: '/youtube', component: () => import('@/views/YouTubeView.vue') },
  {
    path: '/youtube/:id',
    component: () => import('@/views/YouTubeVideoView.vue'),
    meta: { parent: '/youtube' },
  },
  { path: '/genres', component: () => import('@/views/GenresView.vue') },
  {
    path: '/genres/:id',
    component: () => import('@/views/GenreView.vue'),
    meta: { parent: '/genres' },
  },
  { path: '/radio', component: () => import('@/views/RadioStationsView.vue') },
  { path: '/playlists', component: () => import('@/views/PlaylistsView.vue') },
  {
    path: '/playlists/:id',
    component: () => import('@/views/PlaylistView.vue'),
    meta: { parent: '/playlists' },
  },
  { path: '/search', component: () => import('@/views/SearchView.vue') },
]

const router = createRouter({
  history: createWebHistory(generateUrl('/apps/jukebox')),
  routes,
})

export default router
