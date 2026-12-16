<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'

/** Question shown when the user leaves a screen with unsaved changes (Melding: TAK-0053); "Blijven" is the default. */
defineProps<{ labels: string[] | null }>()
defineEmits<{ stay: []; leave: [] }>()
</script>

<template>
  <UiDialog
    :open="labels !== null"
    title="Niet-opgeslagen wijzigingen"
  >
    <p v-if="labels">
      Je hebt niet-opgeslagen wijzigingen in: {{ labels.join(', ') }}. Wil je de pagina verlaten zonder op te slaan?
    </p>
    <template #actions>
      <UiButton
        variant="primary"
        autofocus
        @click="$emit('stay')"
      >
        Blijven
      </UiButton>
      <UiButton @click="$emit('leave')">
        Verlaten zonder opslaan
      </UiButton>
    </template>
  </UiDialog>
</template>
