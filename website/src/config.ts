/**
 * Central download/version config for the site.
 *
 * The app version drives the desktop release-asset URLs, whose filenames embed
 * the version (e.g. jukebox-1.0.0-macos.dmg). It arrives in
 * `PUBLIC_JUKEBOX_APP_VERSION`: the deploy workflow resolves it from the release
 * dispatch, a manual input, or the latest jukebox-flutter release, and
 * `make website-dev` resolves that same latest release once per run. The
 * fallback only covers a bare `astro dev`/`astro build` with no version to hand,
 * so links may point at an older release than the one published.
 */
export const APP_VERSION: string =
  (import.meta.env.PUBLIC_JUKEBOX_APP_VERSION as string | undefined)?.replace(/^v/, '') || '1.0.0'

const APP_REPO = 'chenasraf/jukebox-flutter'
const SERVER_REPO = 'chenasraf/nextcloud-jukebox'
const releaseAsset = (file: string): string =>
  `https://github.com/${APP_REPO}/releases/download/v${APP_VERSION}/${file}`

export const repos = {
  server: `https://github.com/${SERVER_REPO}`,
  app: `https://github.com/${APP_REPO}`,
} as const

/** The server app's Nextcloud App Store listing. */
export const nextcloudAppStore = 'https://apps.nextcloud.com/apps/jukebox'

/**
 * App-store listings — stable IDs, independent of version.
 *
 * The App Store listing is a universal app: the same link installs on iOS and
 * on macOS.
 */
export const stores = {
  googlePlay: 'https://play.google.com/store/apps/details?id=dev.casraf.jukebox',
  fdroid: 'https://f-droid.org/en/packages/dev.casraf.jukebox/',
  appStore: 'https://apps.apple.com/us/app/jukebox-for-nextcloud/id6855270066',
} as const

/** Direct APK downloads — one per Android ABI, for the current version. */
export const androidApks = [
  {
    abi: 'arm64-v8a',
    note: 'most phones since 2017',
    file: `jukebox-${APP_VERSION}-arm64-v8a.apk`,
  },
  {
    abi: 'armeabi-v7a',
    note: 'older 32-bit devices',
    file: `jukebox-${APP_VERSION}-armeabi-v7a.apk`,
  },
  { abi: 'x86_64', note: 'emulators & x86 tablets', file: `jukebox-${APP_VERSION}-x86_64.apk` },
].map((d) => ({ ...d, url: releaseAsset(d.file) }))

/**
 * Desktop builds — release assets for the current version, plus the store
 * listing for platforms that have one.
 */
const desktopBuilds: { os: string; note: string; file: string; store?: string }[] = [
  {
    os: 'macOS',
    note: 'Apple silicon & Intel',
    file: `jukebox-${APP_VERSION}-macos.dmg`,
    store: stores.appStore,
  },
  { os: 'Windows', note: '64-bit', file: `jukebox-${APP_VERSION}-windows-x64.zip` },
  { os: 'Linux', note: 'Standalone binary (x64)', file: `jukebox-${APP_VERSION}-linux-x64.tar.gz` },
]

export const desktopDownloads = desktopBuilds.map((d) => ({ ...d, url: releaseAsset(d.file) }))

/** All release assets for this version live here. */
export const allReleasesUrl = `https://github.com/${APP_REPO}/releases/latest`
