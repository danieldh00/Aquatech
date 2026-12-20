<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'

/** Mail dialog of a final invoice: the parent prefills `mail` and handles `send`. */
defineProps<{ busy: boolean; errors: { to?: string; subject?: string } }>()
const emit = defineEmits<{ send: [] }>()
const open = defineModel<boolean>('open', { required: true })
const mail = defineModel<{ to: string; subject: string; text: string }>('mail', { required: true })
</script>

<template>
  <UiDialog
    v-model:open="open"
    title="Factuur mailen"
  >
    <UiFormGrid :columns="2">
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Aan"
        :error="errors.to"
      >
        <UiInput
          :id="id"
          v-model="mail.to"
          type="email"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Onderwerp"
        :error="errors.subject"
      >
        <UiInput
          :id="id"
          v-model="mail.subject"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Tekst"
        class="full"
      >
        <UiTextarea
          :id="id"
          v-model="mail.text"
          :described-by="describedBy"
          :rows="8"
        />
      </UiField>
    </UiFormGrid>
    <template #actions>
      <UiButton @click="open = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        :busy="busy"
        @click="emit('send')"
      >
        Versturen
      </UiButton>
    </template>
  </UiDialog>
</template>
