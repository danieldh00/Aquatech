<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { deleteLesson, fetchLessons, updateLesson, type InquiryLesson } from '@/api/inquiries'
import { askConfirm } from '@/components/ui/ask-confirm'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiRowMenu from '@/components/ui/UiRowMenu.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { textField, useListAddress } from '@/composables/useListAddress'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'

import LesVelden from './LesVelden.vue'

/** The lessons of all aanvragen (Melding: TAK-0627, ADR 0194), the ones that came back most first. */
const lessons = ref<InquiryLesson[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const search = ref('')

const open = ref(false)
const editing = ref('')
const question = ref('')
const lesson = ref('')
const saving = useSubmit()
const removing = useSubmit()

const sites = { aquatechshop: 'Aquatechshop', aquatechservice: 'Aquatechservice' }
const columns = computed(() => [
  { key: 'question', label: 'Vraag', width: 'large' as const },
  { key: 'site', label: 'Onderdeel' },
  { key: 'lesson', label: 'Geleerd', width: 'large' as const },
  { key: 'uses', label: 'Hoe vaak', align: 'right' as const },
  ...(can('klanten.bewerken') ? [{ key: 'actions', label: '' }] : []),
])
const shown = computed(() => {
  const words = search.value.toLowerCase().split(/\s+/).filter(Boolean)
  return lessons.value.filter((one) => {
    const text = `${one.question} ${one.lesson} ${sites[one.site]}`.toLowerCase()
    return words.every((word) => text.includes(word))
  })
})
const empty = computed(() => {
  if (loading.value) return 'Lessen laden…'
  return lessons.value.length > 0 ? 'Niets gevonden.' : 'Nog geen lessen. Je maakt er een als je een aanvraag afhandelt.'
})

useListAddress({ zoek: textField(search) })

onMounted(async () => {
  try {
    lessons.value = await fetchLessons()
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})

function edit(one: InquiryLesson): void {
  editing.value = one.id
  question.value = one.question
  lesson.value = one.lesson
  saving.error.value = null
  saving.fieldErrors.value = {}
  open.value = true
}

async function save(): Promise<void> {
  open.value = !(await saving.run(async () => {
    const changed = await updateLesson(editing.value, { question: question.value, lesson: lesson.value })
    lessons.value = lessons.value.map((one) => (one.id === changed.id ? changed : one))
  }))
}

async function remove(one: InquiryLesson): Promise<void> {
  if (!(await askConfirm({ title: 'Les verwijderen?', text: `"${one.question}" verdwijnt ook bij de aanvragen. Dit kan niet terug.`, confirm: 'Verwijderen', danger: true }))) return
  await removing.run(async () => {
    await deleteLesson(one.id)
    lessons.value = lessons.value.filter((other) => other.id !== one.id)
  })
}
</script>

<template>
  <UiPageHeader
    title="Geleerd"
    subtitle="Vragen die vaker terugkomen, met wat jullie ervan leerden. Zonder klantgegevens."
  />
  <UiAlert
    v-if="loadError ?? removing.error.value"
    tone="error"
  >
    {{ loadError ?? removing.error.value }}
  </UiAlert>
  <UiInput
    id="geleerd-zoek"
    v-model="search"
    type="search"
    aria-label="Zoeken"
    placeholder="Zoek in de lessen"
    autocomplete="off"
  />
  <UiTable
    :columns="columns"
    :rows="shown"
    :row-key="(row) => row.id"
    caption="Geleerd"
    :empty="empty"
  >
    <template #cell-site="{ row }">
      <UiPill>{{ sites[row.site] }}</UiPill>
    </template>
    <template #cell-actions="{ row }">
      <UiRowMenu :label="`Acties voor ${row.question}`">
        <button
          type="button"
          @click="edit(row)"
        >
          Wijzigen
        </button>
        <button
          v-if="can('klanten.volledig')"
          type="button"
          @click="remove(row)"
        >
          Verwijderen
        </button>
      </UiRowMenu>
    </template>
  </UiTable>
  <UiDialog
    v-model:open="open"
    title="Les wijzigen"
  >
    <UiAlert
      v-if="saving.error.value"
      tone="error"
    >
      {{ saving.error.value }}
    </UiAlert>
    <form
      id="les-wijzigen"
      class="stack"
      @submit.prevent="save"
    >
      <LesVelden
        v-model:question="question"
        v-model:lesson="lesson"
        :field-error="saving.fieldError"
      />
    </form>
    <template #actions>
      <UiButton @click="open = false">
        Annuleren
      </UiButton>
      <UiButton
        type="submit"
        form="les-wijzigen"
        variant="primary"
        :busy="saving.busy.value"
      >
        Opslaan
      </UiButton>
    </template>
  </UiDialog>
</template>
