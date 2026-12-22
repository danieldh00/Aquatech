<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { createBrand, deleteBrand, updateBrand, type Brand } from '@/api/articles'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'

import { toSort } from './indeling-sort'
import { can } from '@/session'

/**
 * Dialog of Artikelen > Indeling to add, change or delete a brand. `editing` is the brand being changed (null = new);
 * the form starts over every time the dialog opens. `saved` carries the message after a save.
 */

const props = defineProps<{ editing: Brand | null }>()
const open = defineModel<boolean>('open', { required: true })
const emit = defineEmits<{ saved: [message: string] }>()

const form = ref({ code: '', name: '', sort: '', archived: false })
const save = useSubmit()
const confirm = ref(false)
const generalError = computed(() => (['code', 'name'].some((name) => save.fieldError(name) !== undefined) ? null : save.error.value))

watch(open, (isOpen) => {
  if (!isOpen) return
  const brand = props.editing
  form.value = { code: brand?.code ?? '', name: brand?.name ?? '', sort: brand === null ? '' : String(brand.sort), archived: brand?.archived ?? false }
  save.error.value = null
  save.fieldErrors.value = {}
  confirm.value = false
})

async function submit(): Promise<void> {
  const current = form.value
  const editing = props.editing
  const ok = await save.run(() =>
    editing === null
      ? createBrand({ code: current.code.trim(), name: current.name, sort: toSort(current.sort), archived: false })
      : updateBrand(editing.id, { name: current.name, sort: toSort(current.sort), archived: current.archived }),
  )
  if (!ok) return
  open.value = false
  emit('saved', editing === null ? `Merk ${current.name.trim()} is toegevoegd.` : `Merk ${current.name.trim()} is opgeslagen.`)
}

async function remove(): Promise<void> {
  const editing = props.editing
  if (editing === null) return
  if (!confirm.value) {
    confirm.value = true
    return
  }
  const ok = await save.run(() => deleteBrand(editing.id))
  confirm.value = false
  if (!ok) return
  open.value = false
  emit('saved', `Merk ${editing.name} is verwijderd.`)
}
</script>

<template>
  <UiDialog
    v-model:open="open"
    :title="editing ? `${editing.name} bewerken` : 'Nieuw merk'"
  >
    <form
      id="brand-form"
      novalidate
      @submit.prevent="submit"
    >
      <UiFormGrid>
        <p
          v-if="editing"
          class="full"
        >
          <span class="muted">Code:</span> {{ editing.code }}
        </p>
        <UiField
          v-else
          v-slot="{ id, describedBy, invalid }"
          label="Code"
          required
          hint="Komt voorop in de artikelcode en kan later niet meer wijzigen."
          :error="save.fieldError('code')"
        >
          <UiInput
            :id="id"
            v-model="form.code"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Naam"
          required
          :error="save.fieldError('name')"
        >
          <UiInput
            :id="id"
            v-model="form.name"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Volgorde"
          :error="save.fieldError('sort')"
        >
          <UiInput
            :id="id"
            v-model="form.sort"
            type="number"
            inputmode="numeric"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <label
          v-if="editing"
          class="check"
        >
          <input
            v-model="form.archived"
            type="checkbox"
          >
          <span>Gearchiveerd</span>
        </label>
        <p
          v-if="editing?.in_use"
          class="hint full"
        >
          In gebruik: archiveren kan wel.
        </p>
        <UiAlert
          v-if="confirm"
          class="full"
          tone="warning"
        >
          Het merk wordt verwijderd. Klik nogmaals om te bevestigen.
        </UiAlert>
        <UiAlert
          v-if="generalError"
          class="full"
          tone="error"
        >
          {{ generalError }}
        </UiAlert>
      </UiFormGrid>
    </form>
    <template #actions>
      <UiButton
        v-if="editing && !editing.in_use && can('artikelen.volledig')"
        :variant="confirm ? 'danger' : 'secondary'"
        :busy="save.busy.value"
        @click="remove"
      >
        {{ confirm ? 'Ja, verwijderen' : 'Verwijderen' }}
      </UiButton>
      <UiButton @click="open = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        type="submit"
        form="brand-form"
        :busy="save.busy.value"
      >
        Opslaan
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.hint,
.muted {
  color: var(--color-text-muted);
}

.check {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: 44px;
}
</style>
