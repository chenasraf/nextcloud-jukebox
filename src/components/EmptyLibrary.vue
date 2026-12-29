<template>
  <NcEmptyContent :name="copy.name" :description="copy.description">
    <template #icon><component :is="copy.icon" /></template>
    <template #action>
      <NcButton v-if="section" @click="openSettings(section)">
        <template #icon><Cog :size="20" /></template>
        {{ t('jukebox', 'Choose folders') }}
      </NcButton>
    </template>
  </NcEmptyContent>
</template>

<script lang="ts">
  import { computed, defineComponent, type PropType } from 'vue'
  import { t } from '@nextcloud/l10n'
  import { useSettingsDialog, type SettingsSection } from '@/composables/useSettingsDialog'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
  import BookOpenVariant from '@icons/BookOpenVariant.vue'
  import Cog from '@icons/Cog.vue'
  import Filmstrip from '@icons/Filmstrip.vue'
  import Music from '@icons/Music.vue'
  import Tag from '@icons/Tag.vue'

  type LibraryKind = 'music' | 'genres' | 'videos' | 'audiobooks'

  /** An empty media library, pointing to the settings where its folders are chosen */
  export default defineComponent({
    name: 'EmptyLibrary',
    components: { NcButton, NcEmptyContent, Cog },
    props: {
      kind: { type: String as PropType<LibraryKind>, required: true },
    },
    setup(props) {
      const scanNote = t('jukebox', 'New files show up after the next scan, which runs every hour.')
      const copy = computed(() => {
        switch (props.kind) {
          case 'genres':
            return {
              name: t('jukebox', 'No genres yet'),
              description: t('jukebox', 'Genres come from the tags of your music files.'),
              icon: Tag,
            }
          case 'videos':
            return {
              name: t('jukebox', 'No videos yet'),
              description:
                t('jukebox', 'Jukebox looks for videos in the folder chosen in your settings.') +
                ' ' +
                scanNote,
              icon: Filmstrip,
            }
          case 'audiobooks':
            return {
              name: t('jukebox', 'No audiobooks yet'),
              description:
                t(
                  'jukebox',
                  'Put .m4b files, or folders of audio files, in the audiobooks folder chosen in your settings.',
                ) +
                ' ' +
                scanNote,
              icon: BookOpenVariant,
            }
          default:
            return {
              name: t('jukebox', 'No music yet'),
              description:
                t('jukebox', 'Jukebox looks for music in the folder chosen in your settings.') +
                ' ' +
                scanNote,
              icon: Music,
            }
        }
      })
      // Genres come from tags, but their files live in the music folder
      const section = computed<SettingsSection>(() =>
        props.kind === 'videos' ? 'videos' : props.kind === 'audiobooks' ? 'audiobooks' : 'music',
      )
      const { openSettings } = useSettingsDialog()
      return { copy, section, openSettings, t }
    },
  })
</script>
