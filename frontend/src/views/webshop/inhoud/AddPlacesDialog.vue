<script setup lang="ts">
import { computed, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { addPlaces, type PlacesAdded } from '@/api/webshop-content'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiHelp from '@/components/ui/UiHelp.vue'

/** Asks for a list of places and makes a draft page for each (ADR 0178). */
const emit = defineEmits<{ close: [], added: [answer: PlacesAdded] }>()

const list = ref('')
/** One name per line, or with commas between them. */
const names = computed(() => [...new Set(list.value.split(/[\n,;]+/).map((name) => name.trim()).filter((name) => name !== ''))])
const error = ref<string | null>(null)
const busy = ref(false)
const open = ref(true)

/** The browser closed the dialog itself (Escape twice); while places are being added it comes back when that fails. */
function closed(): void {
  open.value = false
  if (!busy.value) emit('close')
}

async function add(): Promise<void> {
  if (busy.value) return
  const long = names.value.find((name) => name.length > 60)
  error.value = names.value.length === 0 ? 'Vul minstens één plaats in.' : long !== undefined ? `Deze naam is te lang: ${long}` : null
  if (error.value !== null) return
  busy.value = true
  try {
    emit('added', await addPlaces(names.value))
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'De plaatsen kunnen niet worden toegevoegd.'
    open.value = true
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <UiDialog
    :open="open"
    title="Plaatsen toevoegen"
    @update:open="closed"
  >
    <form
      class="sc-form"
      autocomplete="off"
      @submit.prevent="add"
    >
      <div class="sc-field">
        <UiHelp
          id="add-places-hint"
          text="Eén plaats per regel. Elke plaats krijgt een concept volgens het sjabloon."
        >
          <label for="add-places">Plaatsen</label>
        </UiHelp>
        <textarea
          id="add-places"
          v-model="list"
          aria-describedby="add-places-hint"
          rows="8"
          placeholder="Rhenen&#10;Doorn&#10;Apeldoorn"
        />
      </div>
      <UiAlert
        v-if="error"
        tone="error"
      >
        {{ error }}
      </UiAlert>
    </form>
    <template #actions>
      <UiButton
        :disabled="busy"
        @click="emit('close')"
      >
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        :busy="busy"
        @click="add"
      >
        {{ names.length > 1 ? `${names.length} plaatsen toevoegen` : 'Toevoegen' }}
      </UiButton>
    </template>
  </UiDialog>
</template>
