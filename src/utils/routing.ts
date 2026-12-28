import { useRouter } from 'vue-router'

/**
 * URL-safe base64 of a name, for use as a route segment. Standard base64 can
 * contain `/`, which would split the segment.
 */
export function hashedPath(str: string) {
  const bytes = new TextEncoder().encode(str)
  const binary = Array.from(bytes, (b) => String.fromCharCode(b)).join('')
  return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '')
}

export function getArtistPath(artist: string): string {
  return `/artists/${hashedPath(artist)}`
}

export function getAlbumPath(artist: string, album: string): string {
  return `/albums/${hashedPath(artist)}/${hashedPath(album)}`
}

export function getGenrePath(genre: string): string {
  return `/genres/${hashedPath(genre)}`
}

export function getRadioStationPath(uuid: string): string {
  return `/radio/${uuid}`
}

export function getPodcastPath(id: number): string {
  return `/podcasts/${id}`
}

export function useGoToRoute() {
  const router = useRouter()

  return (route: string) => {
    router.push(route)
  }
}

export function useGoToAlbum() {
  const goToRoute = useGoToRoute()
  return (artist: string, album: string) => goToRoute(getAlbumPath(artist, album))
}

export function useGoToArtist() {
  const goToRoute = useGoToRoute()
  return (artist: string) => goToRoute(getArtistPath(artist))
}

export function useGoToRadioStation() {
  const goToRoute = useGoToRoute()
  return (uuid: string) => goToRoute(getRadioStationPath(uuid))
}

export function useGoToPodcast() {
  const goToRoute = useGoToRoute()
  return (id: number) => goToRoute(getPodcastPath(id))
}
