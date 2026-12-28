<template>
  <div id="jukebox-user-settings">
    <form @submit.prevent="save">
      <fieldset :disabled="loading || saving">
        <NcSettingsSection :name="strings.musicLibrarySettings" id="jukebox-music-library-settings">
          <div class="sections">
            <div class="folder-select-wrapper">
              <div class="input-with-button">
                <NcTextField
                  v-model="musicFolder"
                  :label="strings.musicFolderLabel"
                  :placeholder="strings.musicFolderPlaceholder" />
                <NcButton
                  @click="openFolderPicker('musicFolder')"
                  icon="icon-folder"
                  :aria-label="strings.pickFolder"
                  :title="strings.pickFolder"
                  :disabled="loading"
                  class="folder-button">
                  {{ strings.pickFolder }}
                </NcButton>
              </div>
            </div>
          </div>
        </NcSettingsSection>

        <NcSettingsSection
          id="jukebox-playback-settings"
          :name="t('jukebox', 'Playback')"
          :description="
            t('jukebox', 'How songs in your queue follow each other, and how loud they play.')
          ">
          <div class="sections">
            <fieldset class="choice-group">
              <legend>{{ t('jukebox', 'Between songs') }}</legend>
              <NcCheckboxRadioSwitch
                v-model="musicTransition"
                value="gapless"
                name="music_transition"
                type="radio">
                {{ t('jukebox', 'Play straight on, without a gap') }}
              </NcCheckboxRadioSwitch>
              <NcCheckboxRadioSwitch
                v-model="musicTransition"
                value="crossfade"
                name="music_transition"
                type="radio">
                {{ t('jukebox', 'Crossfade: fade each song into the next') }}
              </NcCheckboxRadioSwitch>
              <NcSelect
                v-if="musicTransition === 'crossfade'"
                v-model="crossfadeSeconds"
                class="crossfade-length"
                :input-label="t('jukebox', 'Crossfade length')"
                :options="crossfadeOptions"
                :reduce="(option: { value: string }) => option.value"
                :clearable="false" />
            </fieldset>
            <fieldset class="choice-group">
              <legend>{{ t('jukebox', 'Even out loudness (ReplayGain)') }}</legend>
              <NcCheckboxRadioSwitch
                v-model="replayGain"
                value="album"
                name="replay_gain"
                type="radio">
                {{ t('jukebox', 'By album: keeps each album’s quiet and loud songs as they are') }}
              </NcCheckboxRadioSwitch>
              <NcCheckboxRadioSwitch
                v-model="replayGain"
                value="track"
                name="replay_gain"
                type="radio">
                {{ t('jukebox', 'By song: every song plays about as loud as the others') }}
              </NcCheckboxRadioSwitch>
              <NcCheckboxRadioSwitch
                v-model="replayGain"
                value="off"
                name="replay_gain"
                type="radio">
                {{ t('jukebox', 'Off') }}
              </NcCheckboxRadioSwitch>
              <p class="hint">
                {{
                  t(
                    'jukebox',
                    'Uses the ReplayGain tags in your files; songs without them play as they are.',
                  )
                }}
              </p>
            </fieldset>
          </div>
        </NcSettingsSection>

        <NcSettingsSection
          :name="strings.podcastLibrarySettings"
          id="jukebox-podcast-library-settings">
          <div class="sections">
            <NcCheckboxRadioSwitch v-model="downloadPodcasts"
              >{{ strings.downloadPodcastsLabel }}
            </NcCheckboxRadioSwitch>

            <div class="folder-select-wrapper">
              <div class="input-with-button">
                <NcTextField
                  v-model="podcastFolder"
                  :label="strings.podcastFolderLabel"
                  :placeholder="strings.podcastFolderPlaceholder" />
                <NcButton
                  @click="openFolderPicker('podcastFolder')"
                  :disabled="loading || !downloadPodcasts"
                  icon="icon-folder"
                  :aria-label="strings.pickFolder"
                  :title="strings.pickFolder"
                  class="folder-button">
                  {{ strings.pickFolder }}
                </NcButton>
              </div>
            </div>
          </div>
        </NcSettingsSection>

        <NcSettingsSection
          :name="strings.audiobooksLibrarySettings"
          id="jukebox-audiobooks-library-settings">
          <div class="sections">
            <div class="folder-select-wrapper">
              <div class="input-with-button">
                <NcTextField
                  v-model="audiobooksFolder"
                  :label="strings.audiobooksFolderLabel"
                  :placeholder="strings.audiobooksFolderPlaceholder" />
                <NcButton
                  @click="openFolderPicker('audiobooksFolder')"
                  icon="icon-folder"
                  :aria-label="strings.pickFolder"
                  :title="strings.pickFolder"
                  :disabled="loading"
                  class="folder-button">
                  {{ strings.pickFolder }}
                </NcButton>
              </div>
            </div>
          </div>
        </NcSettingsSection>

        <NcSettingsSection
          :name="strings.videosLibrarySettings"
          id="jukebox-videos-library-settings">
          <div class="sections">
            <div class="folder-select-wrapper">
              <div class="input-with-button">
                <NcTextField
                  v-model="videosFolder"
                  :label="strings.videosFolderLabel"
                  :placeholder="strings.videosFolderPlaceholder" />
                <NcButton
                  @click="openFolderPicker('videosFolder')"
                  icon="icon-folder"
                  :aria-label="strings.pickFolder"
                  :title="strings.pickFolder"
                  :disabled="loading"
                  class="folder-button">
                  {{ strings.pickFolder }}
                </NcButton>
              </div>
            </div>
          </div>
        </NcSettingsSection>

        <div class="submit-buttons">
          <NcButton type="submit" variant="primary" :disabled="loading || saving">
            <template v-if="saving" #icon><NcLoadingIcon :size="20" /></template>
            {{ strings.save }}
          </NcButton>
        </div>
      </fieldset>
    </form>
  </div>
</template>

<script lang="ts">
  import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'
  import NcTextField from '@nextcloud/vue/components/NcTextField'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import NcSelect from '@nextcloud/vue/components/NcSelect'
  import { axios } from './axios'
  import { n, t } from '@nextcloud/l10n'
  import { getFilePickerBuilder, showError, showSuccess } from '@nextcloud/dialogs'

  export default {
    name: 'JukeboxUserSettings',
    components: {
      NcSettingsSection,
      NcTextField,
      NcButton,
      NcCheckboxRadioSwitch,
      NcLoadingIcon,
      NcSelect,
    },
    data() {
      return {
        loading: false,
        saving: false,
        musicFolder: '',
        podcastFolder: '',
        downloadPodcasts: false,
        audiobooksFolder: '',
        videosFolder: '',
        musicTransition: 'gapless',
        crossfadeSeconds: '4',
        replayGain: 'album',
        crossfadeOptions: ['2', '4', '6', '8', '12'].map((value) => ({
          value,
          label: n('jukebox', '%n second', '%n seconds', Number(value)),
        })),
        strings: {
          musicLibrarySettings: t('jukebox', 'Music Library'),
          podcastLibrarySettings: t('jukebox', 'Podcast Library'),
          musicFolderLabel: t('jukebox', 'Music Folder Path'),
          musicFolderPlaceholder: t('jukebox', 'e.g. Music'),
          podcastFolderLabel: t('jukebox', 'Podcast Download Path'),
          podcastFolderPlaceholder: t('jukebox', 'e.g. Podcasts'),
          audiobooksLibrarySettings: t('jukebox', 'Audiobooks Library'),
          audiobooksFolderLabel: t('jukebox', 'Audiobooks Folder Path'),
          audiobooksFolderPlaceholder: t('jukebox', 'e.g. Audiobooks'),
          videosLibrarySettings: t('jukebox', 'Videos Library'),
          videosFolderLabel: t('jukebox', 'Videos Folder Path'),
          videosFolderPlaceholder: t('jukebox', 'e.g. Videos'),
          downloadPodcastsLabel: t('jukebox', 'Download podcasts for offline playback'),
          pickFolder: t('jukebox', 'Pick a folder'),
          save: t('jukebox', 'Save'),
        },
      }
    },
    created() {
      this.fetchSettings()
    },
    methods: {
      async fetchSettings() {
        this.loading = true
        try {
          const response = await axios.get('/settings')
          const data = response.data
          this.musicFolder = data.music_folder_path || 'Music'
          this.downloadPodcasts = data.download_podcast_episodes || false
          this.podcastFolder = data.podcast_download_path || 'Podcasts'
          this.audiobooksFolder = data.audiobooks_folder_path || 'Audiobooks'
          this.videosFolder = data.videos_folder_path || 'Videos'
          this.musicTransition = data.music_transition || 'gapless'
          this.crossfadeSeconds = data.crossfade_seconds || '4'
          this.replayGain = data.replay_gain || 'album'
        } catch (e) {
          console.error('Failed to fetch settings:', e)
          showError(t('jukebox', 'Couldn’t load your Jukebox settings'))
        } finally {
          this.loading = false
        }
      },
      async save() {
        if (this.saving) return
        this.saving = true
        try {
          this.musicFolder = this.cleanPath(this.musicFolder)
          this.podcastFolder = this.cleanPath(this.podcastFolder)
          this.audiobooksFolder = this.cleanPath(this.audiobooksFolder)
          this.videosFolder = this.cleanPath(this.videosFolder)
          const data = {
            music_folder_path: this.musicFolder,
            download_podcast_episodes: this.downloadPodcasts,
            podcast_download_path: this.podcastFolder,
            audiobooks_folder_path: this.audiobooksFolder,
            videos_folder_path: this.videosFolder,
            music_transition: this.musicTransition,
            crossfade_seconds: this.crossfadeSeconds,
            replay_gain: this.replayGain,
          }
          await axios.put('/settings', { data })
          showSuccess(t('jukebox', 'Settings saved'))
        } catch (e) {
          console.error('Failed to save settings:', e)
          showError(t('jukebox', 'Couldn’t save your settings. Try again in a moment.'))
        } finally {
          this.saving = false
        }
      },
      async openFolderPicker(folderType: string) {
        try {
          const strings = this.strings as Record<string, string>
          const picker = getFilePickerBuilder(strings[`${folderType}Label`] ?? strings.pickFolder)
            .allowDirectories(true)
            .addButton({
              label: t('jukebox', 'Select'),
              callback: (nodes) => {
                const node = nodes?.[0]
                if (!node) return
                const self = this as unknown as Record<string, string>
                self[folderType] = this.cleanPath(node.path)
              },
            })
            .build()

          await picker.pick()
        } catch (e) {
          if ((e as Error).message.includes('No nodes selected')) return
          console.error('Failed to open folder picker:', e)
        }
      },
      t,
      n,
      cleanPath(path: string): string {
        return path.startsWith('/') ? path.slice(1) : path
      },
    },
  }
</script>

<style scoped>
  #jukebox-user-settings {
    .submit-buttons {
      padding: 0 calc(var(--default-grid-baseline) * 7);
    }

    .input-with-button {
      display: flex;
      align-items: flex-end;
      gap: 8px;
    }

    .folder-button {
      flex-shrink: 0;
    }

    .choice-group {
      border: none;
      padding: 0;
      margin: 0;

      legend {
        font-weight: bold;
        margin-bottom: 0.5rem;
      }
    }

    .crossfade-length {
      margin-top: 0.5rem;
      max-width: 20rem;
    }

    .hint {
      color: var(--color-text-maxcontrast);
      margin-top: 0.25rem;
    }

    .sections {
      display: flex;
      flex-direction: column;
      gap: 2rem;
    }
  }
</style>
