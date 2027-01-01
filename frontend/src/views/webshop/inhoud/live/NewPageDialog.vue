<script setup lang="ts">
import { computed, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { savePage, type ContentView } from '@/api/webshop-content'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'

import TextField from '@/page-builder/TextField.vue'

import { PAGE_TYPE_LABELS, SLUG_PATTERN, pageFields, pageForServer, pagePath, type PageType } from '../content-model'

/** Asks the title and the address of a new page and stores it as a draft, so that the page editor can open it. */
const props = defineProps<{ view: ContentView, type: PageType }>()
const emit = defineEmits<{ close: [], made: [slug: string, view: ContentView] }>()

const title = ref('')
/** Null as long as the address follows the title. */
const typedSlug = ref<string | null>(null)
const slug = computed(() => typedSlug.value ?? title.value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/&/g, ' en ').replace(/[^a-z0-9]+/g, '-').slice(0, 60).replace(/^-+|-+$/g, ''))
const error = ref<string | null>(null)
const busy = ref(false)
const open = ref(true)

/** The browser closed the dialog itself (Escape twice). A page that is being made still opens; when that fails, the dialog comes back. */
function closed(): void {
  open.value = false
  if (!busy.value) emit('close')
}

async function make(): Promise<void> {
  const name = slug.value.trim().toLowerCase()
  error.value = null
  if (title.value.trim() === '') error.value = 'Vul een titel in.'
  else if (!SLUG_PATTERN.test(name)) error.value = 'De naam in het adres bestaat uit 3 tot 60 kleine letters, cijfers en streepjes.'
  else if (name === 'over-ons' || props.view.defaults.legal[name] !== undefined || props.view.pages.some((page) => page.slug === name)) error.value = 'Er bestaat al een pagina met deze naam in het adres. Kies een andere naam.'
  if (error.value !== null) return
  busy.value = true
  try {
    const fields = pageFields({ title: title.value.trim(), type: props.type, column: props.type === 'informatie' ? 'over-ons' : 'niet' })
    emit('made', name, await savePage(name, pageForServer(fields), null))
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'De pagina kan niet worden gemaakt.'
    open.value = true
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <UiDialog
    :open="open"
    :title="`Nieuwe pagina: ${PAGE_TYPE_LABELS[type].toLowerCase()}`"
    @update:open="closed"
  >
    <form
      class="sc-form"
      autocomplete="off"
      @submit.prevent="make"
    >
      <TextField
        v-model="title"
        label="Titel"
        :max="120"
      />
      <label class="sc-field">
        Naam in het adres
        <input
          :value="slug"
          maxlength="60"
          @input="typedSlug = ($event.target as HTMLInputElement).value"
        >
        <span class="sc-hint">/{{ pagePath(slug || 'naam', type) }}</span>
      </label>
      <UiAlert
        v-if="error"
        tone="error"
      >
        {{ error }}
      </UiAlert>
      <button
        type="submit"
        hidden
      />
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
        @click="make"
      >
        Pagina maken
      </UiButton>
    </template>
  </UiDialog>
</template>
