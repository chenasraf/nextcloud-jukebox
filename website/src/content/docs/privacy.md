---
title: Jukebox Privacy Policy
description: How the Jukebox server app and the Jukebox companion apps handle your data.
---

_Effective Date: January 1, 2027_

Chen Asraf ("we", "our", or "us") built Jukebox as free, open-source software, provided at no cost
and intended for use as is. This policy covers both parts of Jukebox:

- **The server app** — the Jukebox app installed on a Nextcloud server, including its web interface.
- **The companion apps** — Jukebox for Android, iOS, macOS, Windows and Linux.

---

### 1. Summary

- We do **not** collect, receive, or store any of your data.
- We do **not** operate any servers, databases, or cloud services for Jukebox.
- Your library, history and settings live on **your own Nextcloud server**, and on your devices as a
  local cache.
- There are **no analytics, ads, crash reporting, tracking, or social media plugins** in any part of
  Jukebox.
- Some features use **third-party services** — they are listed in section 5.

---

### 2. Who Is Responsible

- **Chen Asraf** is the author of Jukebox and of this policy. We do not act as data controller or
  processor for your data, because none of it reaches us.
- **The operator of your Nextcloud server** — you, or your server's administrator — is the data
  controller for everything stored on that server.
- **Third-party services** (section 5) are controllers for the data they receive, under their own
  policies.

---

### 3. Server App

- Your music, videos and audiobooks are read from your own Nextcloud files. Their details, such as
  tags, covers and lyrics, are stored in your server's database.
- Your podcast and YouTube subscriptions, saved radio stations, playlists, playback positions,
  bookmarks and listening history are stored on your server. Playlists are visible only to you and
  the users or groups you share them with.
- Downloaded podcast episodes are saved as files in your Nextcloud.
- If the gPodder Sync app is installed on the same server, Jukebox reads and updates its
  subscriptions and episode progress. That data stays on your server.
- The server app contacts outside services on your behalf — podcast feeds, radio stations, Radio
  Browser and YouTube — as described in section 5. Those requests come from your server, not from
  your device.

---

### 4. Companion Apps

#### Sign-in

- The apps sign in with the Nextcloud Login Flow v2.
- Your server address, login name and an app-specific password are kept on your device in encrypted
  storage.
- Your credentials are never sent to us.
- Signing out deletes them from the device and revokes the app password on your server.

#### Data sent to your server

- Your Nextcloud login name, which may be your email address, is sent to your Nextcloud server with
  every request to sign you in.
- What you play and where you stop is sent to your server, so you can pick up where you left off on
  any device. It is tagged with a random identifier the app creates, not with details of your
  device.
- Everything you change — subscriptions, playlists, bookmarks, played marks — is sent directly to
  your Nextcloud server and stored there.
- None of it is sent to us.

#### Data on your device

- The apps cache your library, covers, preferences and pending changes on your device for offline
  use and faster loading.
- Episodes and audiobooks you download are stored on your device until you remove them or sign out.
- The apps keep a diagnostic log on your device, with your server address and login name masked. It
  leaves your device only if you choose to copy or share it.

#### Notifications

- The Android app can receive notifications through UnifiedPush, using a distributor app you choose.
  Your Nextcloud server sends each notification, encrypted, to that distributor's push server, and
  only your device can decrypt it.
- Without a distributor, the apps check your Nextcloud server for notifications in the background.

---

### 5. Third-Party Services

- **Nextcloud** _(both)_ — stores your data and handles sign-in. Your server's administrator is
  responsible for it.
- **Podcast hosts** _(server app)_ — your server fetches the feeds you subscribe to, and their
  covers, chapters and episodes. Episodes you play in the apps are streamed through your server, so
  the podcast host sees your server's address, not your device's. Podcast hosts may count downloads
  under their own policies.
- **Radio stations and Radio Browser** _(server app)_:
  - Your server finds stations through [Radio Browser](https://www.radio-browser.info), sending the
    search terms you enter, and tells Radio Browser which station is played so its popularity counts
    stay accurate. Only the station is sent, not who played it.
  - Your server fetches station logos from Radio Browser or the station's website, and streams the
    stations you play, so the station sees your server's address, not your device's.
- **YouTube** _(both)_:
  - When you add a video or follow a channel, your server fetches its title, channel and picture
    from YouTube, and checks followed channels for new videos every hour.
  - Videos play in YouTube's own embedded player, using YouTube's privacy-enhanced mode
    (youtube-nocookie.com), and thumbnails load from YouTube's image servers. These requests are
    made directly from your device or browser, so YouTube receives your device's address and the
    videos you watch. On Windows and Linux, videos open on YouTube in your browser.
  - See the [Google privacy policy](https://policies.google.com/privacy).
- **Google Cast** _(Android and iOS apps)_ — when you cast to a Chromecast, the receiver gets the
  title and cover of what is playing and a temporary link that plays it from your server without
  your password. The link expires after six hours. See the
  [Google privacy policy](https://policies.google.com/privacy).
- **UnifiedPush distributor** _(Android app)_ — the push service you choose delivers encrypted
  notifications, under its own policy.
- **App stores** _(companion apps)_ — Google Play, the App Store and F-Droid may collect data under
  their own policies when you download the apps.

The F-Droid build leaves out Google Cast.

We do **not** sell, rent, or share your data with anyone.

---

### 6. Legal Basis

- We process no personal data, so we rely on no legal basis for processing.
- Jukebox contacts a third party only when you use the feature that needs it — subscribing to a
  podcast, playing a station, watching a YouTube video, or casting. This is necessary to provide the
  feature you asked for.
- Processing on your Nextcloud server happens under the legal basis of its operator.

---

### 7. Permissions

The companion apps may ask for:

- **Internet and network state** — to connect to your Nextcloud server and know when you are
  offline.
- **Notifications** — to tell you about new episodes and videos.
- **Local network** _(iOS and macOS)_ — to reach a server on your home network and find cast
  devices.
- **Background playback and downloads** — to keep playing with the screen off and finish long
  downloads.

The apps do not use your camera, microphone, location or contacts. You can revoke any permission in
your device settings.

---

### 8. Data Retention

- **We** keep no data, so there is nothing for us to retain.
- **On your server** — your data is kept until you or your administrator delete it.
- **On your devices** — cached data and downloads are kept until you remove them, log out or clear
  the app's storage.

---

### 9. Your Rights

Under the GDPR and similar laws, you have the right to access, correct, delete, restrict, object to
the processing of, and receive a copy of your personal data.

- **Data on your server** — exercise these rights in Jukebox itself, or with your server's
  administrator.
- **Data on your devices** — log out of the app, or clear its storage in your device settings.
- **App access** — revoke the app password in your Nextcloud security settings at any time.
- **Third-party services** — contact the service, using the links in section 5.

You also have the right to lodge a complaint with the data protection supervisory authority in the
country where you live or work. In the EU, the
[European Data Protection Board](https://www.edpb.europa.eu/about-edpb/about-edpb/members_en) lists
every national authority.

---

### 10. Security

- All connections to your Nextcloud server use the security your server provides, such as HTTPS.
- Credentials are kept in your device's encrypted storage.
- No method of transmission or storage is completely secure, and we cannot guarantee absolute
  security.

---

### 11. Children's Privacy

Jukebox is not intended for anyone under the age of 13. We do not knowingly collect personal
information from children under 13.

---

### 12. Changes to This Policy

We may update this policy from time to time. Changes are posted on this page with a new effective
date. Please review this page periodically.

---

### 13. Contact Us

For privacy questions or requests about this policy:

**Chen Asraf** Email: contact [at] casraf [dot] dev

---

**&copy; 2027 Chen Asraf. All rights reserved.**
