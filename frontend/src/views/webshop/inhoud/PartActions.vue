<script setup lang="ts">
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import { can } from '@/session'

/** The buttons under a part, as in the old screen: save, preview, publish, discard the draft, put the previous version back. */
defineProps<{ hasDraft: boolean, canRevert: boolean, busy: boolean, error: string | null }>()

defineEmits<{ act: [action: 'save' | 'preview' | 'publish' | 'discard' | 'revert'] }>()
</script>

<template>
  <div class="sc-actions">
    <UiButton
      :disabled="busy"
      @click="$emit('act', 'save')"
    >Concept opslaan</UiButton>
    <UiButton
      :disabled="busy"
      @click="$emit('act', 'preview')"
    >Voorbeeld bekijken</UiButton>
    <UiButton
      v-if="can('webshop.publiceren')"
      variant="primary"
      :disabled="busy"
      @click="$emit('act', 'publish')"
    >Publiceren</UiButton>
    <UiButton
      v-if="can('webshop.publiceren')"
      variant="ghost"
      :disabled="busy || !hasDraft"
      @click="$emit('act', 'discard')"
    >Concept weggooien</UiButton>
    <UiButton
      v-if="can('webshop.publiceren')"
      variant="ghost"
      :disabled="busy || !canRevert"
      @click="$emit('act', 'revert')"
    >Vorige versie terugzetten</UiButton>
  </div>
  <UiAlert
    v-if="error"
    class="sc-error"
    tone="error"
  >
    {{ error }}
  </UiAlert>
</template>
