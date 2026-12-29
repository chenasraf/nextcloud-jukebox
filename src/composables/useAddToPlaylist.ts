import { ref } from 'vue'

export interface PlaylistTarget {
  type: 'track' | 'podcast' | 'video' | 'youtube' | 'radio' | 'chapter'
  /** A station's Radio Browser UUID, a chapter's "bookId:position"; the database id for everything else */
  id: number | string
}

/** What's waiting to go into a playlist; the dialog in App.vue shows while it isn't empty */
const pending = ref<PlaylistTarget[]>([])

/** Ask which playlist these go in */
function addToPlaylist(items: PlaylistTarget[]) {
  pending.value = items
}

export function useAddToPlaylist() {
  return { pending, addToPlaylist, close: () => (pending.value = []) }
}
