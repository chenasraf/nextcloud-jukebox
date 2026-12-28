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
  </NcDialog>
</template>

<script lang="ts">
  import { defineComponent, ref, computed } from 'vue'
  import { t } from '@nextcloud/l10n'
  import NcDialog from '@nextcloud/vue/components/NcDialog'
  import NcTextField from '@nextcloud/vue/components/NcTextField'
  import { axios } from '@/axios'
  import type { PodcastSubscription } from '@/models/media'

  export default defineComponent({
    name: 'AddPodcastModal',
    components: { NcDialog, NcTextField },
    emits: {
      'add-subscription': (_subscription: PodcastSubscription) => true,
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

      return { rssUrl, error, buttons, submitFromField, t }
    },
  })
</script>
