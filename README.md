<!--
SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
SPDX-License-Identifier: CC0-1.0
-->

# Jukebox

**Jukebox** turns your Nextcloud into a media player for everything you listen to and watch: the
music, audiobooks and videos in your files, the podcasts you follow, internet radio and YouTube. One
player, one queue and one search for all of it, and it remembers where you stopped.

![Podcasts, with the episodes to continue and the ones up next](screenshots/podcasts-v1.0.0.png)

| ![A playlist of songs, episodes, a chapter and a station, with the queue](screenshots/playlist-v1.0.0.png) | ![An audiobook with a bookmark and its chapters](screenshots/audiobook-v1.0.0.png) |
| :--------------------------------------------------------------------------------------------------------: | :--------------------------------------------------------------------------------: |
|           ![An album, with details about the song that's playing](screenshots/album-v1.0.0.png)            |         ![A podcast episode's show notes](screenshots/podcast-v1.0.0.png)          |
|                ![The videos of a followed YouTube channel](screenshots/youtube-v1.0.0.png)                 |   ![Radio stations, with the song one is playing](screenshots/radio-v1.0.0.png)    |

## Features

### 🎵 Music

- Browse the music in your files by track, album, artist or genre, with cover art from the files'
  tags
- Songs play gapless or crossfade into each other, at even loudness with ReplayGain, by album or by
  song
- Lyrics from the song's tags or an `.lrc` file next to it, following along line by line when
  they're timed
- Multi-disc albums play in disc and track order

### 🎙️ Podcasts

- Subscribe to any podcast feed, or bring your subscriptions over from another app as an OPML file
- **Continue listening** and **Up next** rows keep the episodes you're in the middle of apart from
  what comes next, in the order you choose per show: newest first, or from the start
- Two-way sync with phone apps such as AntennaPod through the
  [gPodder Sync](https://apps.nextcloud.com/apps/gpoddersync) app: subscriptions and listening
  progress travel in both directions
- A notification when a show puts out an episode
- Full show notes and chapters, playback speed, skip back and ahead, and skipping intros
- Download episodes to your files, by hand or as they come out
- Favorite shows and sort them into groups of your own

### 📚 Audiobooks

- Listen to `.m4b` books or folders of audio files, with chapters, and series gathered together
- Pick up every book where you left off
- Bookmark places in a book, with notes
- Playback speed and a sleep timer

### 🎬 Videos

- Watch the videos in your files, MKV included, with posters and subtitles from `.srt` and `.vtt`
  files next to the video
- Episodes of a show gather on its own page, by season
- A **Continue watching** row picks up each video where you stopped
- Add YouTube videos by link and follow channels to get their uploads, with no Google account or API
  key

### 📻 Internet radio

- Find stations from around the world through [radio-browser.info](https://www.radio-browser.info/)
  and keep your favorites, sorted into groups
- See the song a station is playing
- Stations reconnect by themselves when the stream drops

### 📋 Playlists

- Mix songs, podcast episodes, audiobook chapters, videos, YouTube videos and radio stations in one
  playlist, and carry on from where you left it
- Smart playlists fill themselves from rules: genre, artist, year, how recently something was added,
  or only the episodes you haven't played
- Share playlists with other people and groups on your Nextcloud
- Import and download playlists as M3U files, or open them in other players over WebDAV

### 🎛️ Player

- One queue for everything: play next, add to the end, reorder by dragging. The queue and your place
  in it are still there when you come back
- A sidebar with the queue, lyrics and details about what's playing stays open while you browse
- Keyboard shortcuts for playback, speed, volume and the sidebar panels
- Search your whole library at once, from Jukebox or from Nextcloud's own search
- Your library follows your files: music, audiobooks and videos you add show up on their own, and
  files you delete leave the library
- Open any song, album, audiobook or video in Files

<!-- Companion Apps: uncomment once the apps are live in the stores.

## Companion Apps

Jukebox also has companion apps for mobile and desktop that play your music, podcasts, audiobooks,
radio, videos and YouTube from your Nextcloud, with downloads for offline listening and background
playback.

- [Android (Google Play)](https://play.google.com/store/apps/details?id=dev.casraf.jukebox)
- [Android (F-Droid)](https://f-droid.org/en/packages/dev.casraf.jukebox/)
- [iOS/macOS (App Store)](https://apps.apple.com/us/app/jukebox-for-nextcloud/id6855270066)

The apps collect no analytics and keep your data on your Nextcloud server — see the
[privacy policy](https://casraf.dev/jukebox-privacy-policy).

The repository for the companion apps is [here](https://github.com/chenasraf/jukebox-flutter). If
you have issues that are specific to the apps and not the core Nextcloud app, please open an issue
there.

-->

## Installation

Download the app from [Nextcloud's App Store](https://apps.nextcloud.com/apps/jukebox) through your
Nextcloud instance.

If you prefer to download manually, you can download the latest version from GitHub and install
directly:

1. Place this app in **nextcloud/apps/** or **nextcloud/custom_apps/**

2. Here is a quick installation script you can use as base. Modify the first variable lines to match
   your setup:

   ```bash
   pushd "/path/to/root/of/nextcloud/custom_apps"

   APPVER=$(curl -s https://api.github.com/repos/chenasraf/nextcloud-jukebox/releases/latest | grep tag_name | grep -Eo 'v[^"]+') && \
   curl -L https://github.com/chenasraf/nextcloud-jukebox/releases/download/${APPVER}/jukebox-${APPVER}.tar.gz -o jukebox.tar.gz && \
   tar xfv jukebox.tar.gz && \
   rm -rf jukebox.tar.gz
   ```

3. Then enable the app as you normally would from Nextcloud's Apps page.

## Contributing

I am developing this package on my free time, so any support, whether code, issues, or just stars is
very helpful to sustaining its life. If you are feeling incredibly generous and would like to donate
just a small amount to help sustain this project, I would be very very thankful!

<a href='https://ko-fi.com/casraf' target='_blank'>
  <img height='36' style='border:0px;height:36px;'
    src='https://cdn.ko-fi.com/cdn/kofi1.png?v=3'
    alt='Buy Me a Coffee at ko-fi.com' />
</a>

I welcome any issues or pull requests on GitHub. If you find a bug, or would like a new feature,
don't hesitate to open an appropriate issue and I will do my best to reply promptly.

## Development

### Automation

Most development processes are automated:

- **GitHub Actions** run tests, builds, and validations on each push or pull request.
- **Pre-commit formatting** is handled by [lint-staged](https://github.com/okonet/lint-staged),
  which automatically formats code before committing:

> 🛠️ The NPM package [husky](https://www.npmjs.com/package/husky) takes care of installing the
> pre-commit hook automatically after `pnpm install`.

---

### Manual Commands

While automation handles most workflows, the following commands are available for local development
and debugging:

#### Build the App

```bash
make
```

Installs dependencies and compiles frontend/backend assets.

#### Run Tests

```bash
make test-docker                                   # inside a running Nextcloud dev container
NEXTCLOUD_ROOT=/path/to/nextcloud/server make test # against a local Nextcloud checkout
```

Tests boot a real Nextcloud: `tests/unit` holds unit tests, and `tests/integration` holds tests that
use the server's database. CI runs both against MySQL and PostgreSQL.

#### Format & Lint

```bash
make format   # Auto-fix code style
make lint     # Check code quality
```

#### Generate OpenAPI Docs

```bash
make openapi
```

Output is saved to `build/openapi/openapi.json`.

#### Packaging for Release

```bash
make appstore    # Production build for Nextcloud app store
make source      # Full source package
make distclean   # Clean build artifacts and dependencies
```

#### Sign Releases

After uploading the archive to GitHub:

```bash
make sign
```

Downloads the `.tar.gz` release, verifies it, and prints a SHA-512 signature using your key at
`~/.nextcloud/certificates/jukebox.key`.
