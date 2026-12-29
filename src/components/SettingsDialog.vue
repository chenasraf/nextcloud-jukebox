<template>
  <NcAppSettingsDialog
    :open="open"
    :name="t('jukebox', 'Jukebox settings')"
    show-navigation
    @update:open="$emit('update:open', $event)">
    <NcAppSettingsSection id="jukebox-settings-music" :name="t('jukebox', 'Music')">
      <FolderField
        v-model="settings.music_folder_path"
        :label="t('jukebox', 'Music folder')"
        :placeholder="t('jukebox', 'e.g. Music')"
        :disabled="loading"
        @commit="save({ music_folder_path: $event })" />
    </NcAppSettingsSection>

    <NcAppSettingsSection id="jukebox-settings-playback" :name="t('jukebox', 'Playback')">
      <p class="hint">
        {{ t('jukebox', 'How songs in your queue follow each other, and how loud they play.') }}
      </p>
      <fieldset class="choice-group" :disabled="loading">
        <legend>{{ t('jukebox', 'Between songs') }}</legend>
        <NcCheckboxRadioSwitch
          :model-value="settings.music_transition"
          value="gapless"
          name="music_transition"
          type="radio"
          @update:model-value="save({ music_transition: 'gapless' })">
          {{ t('jukebox', 'Play straight on, without a gap') }}
        </NcCheckboxRadioSwitch>
        <NcCheckboxRadioSwitch
          :model-value="settings.music_transition"
          value="crossfade"
          name="music_transition"
          type="radio"
          @update:model-value="save({ music_transition: 'crossfade' })">
          {{ t('jukebox', 'Crossfade: fade each song into the next') }}
        </NcCheckboxRadioSwitch>
        <NcSelect
          v-if="settings.music_transition === 'crossfade'"
          :model-value="settings.crossfade_seconds"
          class="crossfade-length"
          :input-label="t('jukebox', 'Crossfade length')"
          :options="crossfadeOptions"
          :reduce="(option: { value: string }) => option.value"
          :clearable="false"
          @update:model-value="save({ crossfade_seconds: $event })" />
      </fieldset>
      <fieldset class="choice-group" :disabled="loading">
        <legend>{{ t('jukebox', 'Even out loudness (ReplayGain)') }}</legend>
        <NcCheckboxRadioSwitch
          v-for="option in replayGainOptions"
          :key="option.value"
          :model-value="settings.replay_gain"
          :value="option.value"
          name="replay_gain"
          type="radio"
          @update:model-value="save({ replay_gain: option.value })">
          {{ option.label }}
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
    </NcAppSettingsSection>

    <NcAppSettingsSection id="jukebox-settings-podcasts" :name="t('jukebox', 'Podcasts')">
      <NcCheckboxRadioSwitch
        :model-value="settings.download_podcast_episodes"
        :disabled="loading"
        type="switch"
        @update:model-value="save({ download_podcast_episodes: $event })">
        {{ t('jukebox', 'Download podcasts for offline playback') }}
      </NcCheckboxRadioSwitch>
      <FolderField
        v-model="settings.podcast_download_path"
        :label="t('jukebox', 'Podcast download folder')"
        :placeholder="t('jukebox', 'e.g. Podcasts')"
        :disabled="loading || !settings.download_podcast_episodes"
        @commit="save({ podcast_download_path: $event })" />
      <div class="skip-choices">
        <NcSelect
          v-for="direction in skipDirections"
          :key="direction.key"
          :model-value="settings[`podcast_skip_${direction.key}`]"
          :input-label="direction.label"
          :options="skipOptions"
          :reduce="(option: { value: string }) => option.value"
          :clearable="false"
          :disabled="loading"
          @update:model-value="save({ [`podcast_skip_${direction.key}`]: $event })" />
      </div>
    </NcAppSettingsSection>

    <NcAppSettingsSection id="jukebox-settings-audiobooks" :name="t('jukebox', 'Audiobooks')">
      <FolderField
        v-model="settings.audiobooks_folder_path"
        :label="t('jukebox', 'Audiobooks folder')"
        :placeholder="t('jukebox', 'e.g. Audiobooks')"
        :disabled="loading"
        @commit="save({ audiobooks_folder_path: $event })" />
      <div class="skip-choices">
        <NcSelect
          v-for="direction in skipDirections"
          :key="direction.key"
          :model-value="settings[`audiobook_skip_${direction.key}`]"
          :input-label="direction.label"
          :options="skipOptions"
          :reduce="(option: { value: string }) => option.value"
          :clearable="false"
          :disabled="loading"
          @update:model-value="save({ [`audiobook_skip_${direction.key}`]: $event })" />
      </div>
    </NcAppSettingsSection>

    <NcAppSettingsSection id="jukebox-settings-videos" :name="t('jukebox', 'Videos')">
      <FolderField
        v-model="settings.videos_folder_path"
        :label="t('jukebox', 'Videos folder')"
        :placeholder="t('jukebox', 'e.g. Videos')"
        :disabled="loading"
        @commit="save({ videos_folder_path: $event })" />
    </NcAppSettingsSection>
  </NcAppSettingsDialog>
</template>

<script lang="ts">
  import { defineComponent, reactive, ref, watch } from 'vue'
  import { n, t } from '@nextcloud/l10n'
  import { showError } from '@nextcloud/dialogs'
  import NcAppSettingsDialog from '@nextcloud/vue/components/NcAppSettingsDialog'
  import NcAppSettingsSection from '@nextcloud/vue/components/NcAppSettingsSection'
  import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
  import NcSelect from '@nextcloud/vue/components/NcSelect'
  import FolderField from '@/components/FolderField.vue'
  import { axios } from '@/axios'
  import playback, { SKIP_SECONDS } from '@/composables/usePlayback'

  interface Settings {
    music_folder_path: string
    download_podcast_episodes: boolean
    podcast_download_path: string
    audiobooks_folder_path: string
    videos_folder_path: string
    music_transition: 'gapless' | 'crossfade'
    crossfade_seconds: string
    replay_gain: 'album' | 'track' | 'off'
    podcast_skip_back: string
    podcast_skip_forward: string
    audiobook_skip_back: string
    audiobook_skip_forward: string
  }

  const PLAYBACK_KEYS: (keyof Settings)[] = [
    'music_transition',
    'crossfade_seconds',
    'replay_gain',
    'podcast_skip_back',
    'podcast_skip_forward',
    'audiobook_skip_back',
    'audiobook_skip_forward',
  ]

  /** The listener's Jukebox settings; each change is saved as it's made */
  export default defineComponent({
    name: 'SettingsDialog',
    components: {
      NcAppSettingsDialog,
      NcAppSettingsSection,
      NcCheckboxRadioSwitch,
      NcSelect,
      FolderField,
    },
    props: {
      open: { type: Boolean, required: true },
    },
    emits: ['update:open'],
    setup(props) {
      const settings = reactive<Settings>({
        music_folder_path: 'Music',
        download_podcast_episodes: false,
        podcast_download_path: 'Podcasts',
        audiobooks_folder_path: 'Audiobooks',
        videos_folder_path: 'Videos',
        music_transition: 'gapless',
        crossfade_seconds: '4',
        replay_gain: 'album',
        podcast_skip_back: '15',
        podcast_skip_forward: '30',
        audiobook_skip_back: '15',
        audiobook_skip_forward: '30',
      })
      const loading = ref(false)

      // Read fresh each time it opens: another tab or device may have changed them
      const load = async () => {
        loading.value = true
        try {
          const { data } = await axios.get('/settings')
          settings.music_folder_path = data.music_folder_path || 'Music'
          settings.download_podcast_episodes = !!data.download_podcast_episodes
          settings.podcast_download_path = data.podcast_download_path || 'Podcasts'
          settings.audiobooks_folder_path = data.audiobooks_folder_path || 'Audiobooks'
          settings.videos_folder_path = data.videos_folder_path || 'Videos'
          settings.music_transition = data.music_transition || 'gapless'
          settings.crossfade_seconds = data.crossfade_seconds || '4'
          settings.replay_gain = data.replay_gain || 'album'
          settings.podcast_skip_back = data.podcast_skip_back || '15'
          settings.podcast_skip_forward = data.podcast_skip_forward || '30'
          settings.audiobook_skip_back = data.audiobook_skip_back || '15'
          settings.audiobook_skip_forward = data.audiobook_skip_forward || '30'
        } catch (err) {
          console.error('Failed to load settings:', err)
          showError(t('jukebox', 'Couldn’t load your Jukebox settings'))
        } finally {
          loading.value = false
        }
      }
      watch(
        () => props.open,
        (open) => {
          if (open) load()
        },
        { immediate: true },
      )

      const save = async (change: Partial<Settings>) => {
        const before = { ...settings }
        Object.assign(settings, change)
        try {
          await axios.put('/settings', { data: change })
          if (Object.keys(change).some((key) => PLAYBACK_KEYS.includes(key as keyof Settings))) {
            playback.reloadPlaybackSettings()
          }
        } catch (err) {
          console.error('Failed to save settings:', err)
          Object.assign(settings, before)
          showError(t('jukebox', 'Couldn’t save your settings. Try again in a moment.'))
        }
      }

      const crossfadeOptions = ['2', '4', '6', '8', '12'].map((value) => ({
        value,
        label: n('jukebox', '%n second', '%n seconds', Number(value)),
      }))
      const replayGainOptions = [
        {
          value: 'album' as const,
          label: t('jukebox', 'By album: keeps each album’s quiet and loud songs as they are'),
        },
        {
          value: 'track' as const,
          label: t('jukebox', 'By song: every song plays about as loud as the others'),
        },
        { value: 'off' as const, label: t('jukebox', 'Off') },
      ]

      // The player's skip buttons, for podcasts and audiobooks each
      const skipOptions = SKIP_SECONDS.map((seconds) => ({
        value: String(seconds),
        label: n('jukebox', '%n second', '%n seconds', seconds),
      }))
      const skipDirections = [
        { key: 'back' as const, label: t('jukebox', 'Skip back') },
        { key: 'forward' as const, label: t('jukebox', 'Skip ahead') },
      ]

      return {
        settings,
        loading,
        save,
        crossfadeOptions,
        replayGainOptions,
        skipOptions,
        skipDirections,
        t,
      }
    },
  })
</script>

<style scoped lang="scss">
  .choice-group {
    border: none;
    padding: 0;
    margin: 0 0 1.5rem;

    legend {
      font-weight: bold;
      margin-bottom: 0.5rem;
    }
  }

  .skip-choices {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem 1rem;
    margin-top: 1rem;

    > * {
      flex: 1 1 12rem;
      max-width: 16rem;
    }
  }

  .crossfade-length {
    margin-top: 0.5rem;
    max-width: 20rem;
  }

  .hint {
    color: var(--color-text-maxcontrast);
    margin-bottom: 0.75rem;
  }
</style>
