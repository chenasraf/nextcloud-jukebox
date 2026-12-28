<template>
  <NcDialog
    :name="t('jukebox', 'Add podcast')"
    :buttons="buttons"
    size="normal"
    close-on-click-outside
    @closing="$emit('close')">
    <NcTextField
      v-model="rssUrl"
      :label="t('jukebox', 'RSS feed URL')"
      placeholder="https://example.com/feed.xml"
      type="url"
      :error="error !== ''"
      :helper-text="error"
      autofocus
      @update:model-value="error = ''"
      @keydown.enter.prevent="submitFromField"
      @keydown.esc="$emit('close')" />

    <div class="import">
      <p>{{
        t(
          'jukebox',
          'Moving from another podcast app? Export your podcasts there as an OPML file and import it here.',
        )
      }}</p>
      <input
        ref="fileInput"
        type="file"
        accept=".opml,.xml,text/x-opml,application/xml,text/xml"
        class="hidden-input"
        @change="importFile" />
      <NcButton :disabled="importing" @click="fileInput?.click()">
        <template #icon>
          <NcLoadingIcon v-if="importing" :size="20" />
          <FileUploadOutline v-else :size="20" />
        </template>
        {{ t('jukebox', 'Import from a file') }}
      </NcButton>
    </div>
  </NcDialog>
</template>

<script lang="ts">
  import { defineComponent, ref, computed } from 'vue'
  import { t } from '@nextcloud/l10n'
  import NcDialog from '@nextcloud/vue/components/NcDialog'
  import NcTextField from '@nextcloud/vue/components/NcTextField'
  import NcButton from '@nextcloud/vue/components/NcButton'
  import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
  import FileUploadOutline from '@icons/FileUploadOutline.vue'
  import { n } from '@nextcloud/l10n'
  import { showError, showSuccess } from '@nextcloud/dialogs'
  import { axios } from '@/axios'
  import type { PodcastSubscription } from '@/models/media'

  export default defineComponent({
    name: 'AddPodcastModal',
    components: { NcDialog, NcTextField, NcButton, NcLoadingIcon, FileUploadOutline },
    emits: {
      'add-subscription': (_subscription: PodcastSubscription) => true,
      imported: (_subscriptions: PodcastSubscription[]) => true,
      close: () => true,
    },
    setup(_, { emit }) {
      const rssUrl = ref('')
      const error = ref('')
      const submitting = ref(false)

      const isValid = computed(() => {
        try {
          const url = new URL(rssUrl.value.trim())
          return url.protocol === 'http:' || url.protocol === 'https:'
        } catch {
          return false
        }
      })

      const errorMessage = (err: unknown): string => {
        const response = (err as { response?: { status?: number; data?: { error?: string } } })
          ?.response
        if (response?.status === 400) {
          return response.data?.error === 'Invalid URL'
            ? t('jukebox', 'That isn’t a valid feed address.')
            : t('jukebox', 'Couldn’t read a podcast feed at that address.')
        }
        return t('jukebox', 'Couldn’t add the podcast. Try again in a moment.')
      }

      /** Resolves false on failure, which keeps the dialog open */
      const submit = async (): Promise<boolean> => {
        if (!isValid.value || submitting.value) {
          return false
        }
        submitting.value = true
        try {
          const res = await axios.post('/podcasts/subscriptions', { url: rssUrl.value.trim() })
          emit('add-subscription', res.data.subscription)
          return true
        } catch (err) {
          error.value = errorMessage(err)
          return false
        } finally {
          submitting.value = false
        }
      }

      // The dialog ignores Enter and Escape typed into a field, so the field
      // handles both: Enter submits (closing on success), Escape closes.
      const submitFromField = async () => {
        if (await submit()) {
          emit('close')
        }
      }

      const buttons = computed(() => [
        { label: t('jukebox', 'Cancel'), variant: 'secondary' as const },
        {
          label: t('jukebox', 'Add'),
          variant: 'primary' as const,
          disabled: !isValid.value || submitting.value,
          callback: submit,
        },
      ])

      const fileInput = ref<HTMLInputElement | null>(null)
      const importing = ref(false)
      const importFile = async () => {
        const file = fileInput.value?.files?.[0]
        if (!file) return
        importing.value = true
        try {
          const res = await axios.post('/podcasts/opml', { opml: await file.text() })
          const { added, existing, subscriptions } = res.data
          if (added > 0) {
            showSuccess(
              n(
                'jukebox',
                'Added %n podcast. Its episodes appear in a few minutes.',
                'Added %n podcasts. Their episodes appear in a few minutes.',
                added,
              ),
            )
          } else {
            showSuccess(
              n(
                'jukebox',
                'You’re already subscribed to the podcast in that file.',
                'You’re already subscribed to all %n podcasts in that file.',
                existing,
              ),
            )
          }
          emit('imported', subscriptions)
          emit('close')
        } catch (err) {
          const message = (err as { response?: { data?: { error?: string } } })?.response?.data
            ?.error
          showError(
            message === 'The file lists no podcasts'
              ? t('jukebox', 'That file doesn’t list any podcasts.')
              : message === 'Not an OPML file'
                ? t('jukebox', 'That isn’t an OPML file.')
                : t('jukebox', 'Couldn’t import the file. Try again in a moment.'),
          )
        } finally {
          importing.value = false
          if (fileInput.value) fileInput.value.value = ''
        }
      }

      return { rssUrl, error, buttons, submitFromField, fileInput, importing, importFile, t }
    },
  })
</script>

<style scoped lang="scss">
  .import {
    margin-top: 1.5rem;
    padding-top: 1rem;
    border-top: 1px solid var(--color-border);
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.5rem;

    p {
      color: var(--color-text-maxcontrast);
    }
  }

  .hidden-input {
    display: none;
  }
</style>
