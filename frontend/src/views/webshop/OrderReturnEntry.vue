<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { enterReturn, fetchEnterable, reasonLabel, returnStatusTone, RETURN_STATUS_LABELS, type EnterableReturn } from '@/api/webshop-returns'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'

/**
 * Returns of one order and entering a new one (ADR 0173, Melding: TAK-0370): staff can always do this for what was
 * delivered, for every customer type and without a period. The return then follows the normal steps under Retouren.
 */

const props = defineProps<{ orderId: string }>()

const known = ref<EnterableReturn | null>(null)
const loadError = ref<string | null>(null)
const open = ref(false)
const quantities = ref<Record<string, string>>({})
const reason = ref('')
const note = ref('')
const formError = ref<string | null>(null)
const saving = useSubmit()

const mayEnter = computed(() => can('verkooporders.retour') && (known.value?.lines.length ?? 0) > 0)
const reasonOptions = computed(() => [{ value: '', label: 'Kies een reden' }, ...(known.value?.reasons ?? []).map((key) => ({ value: key, label: reasonLabel(key) }))])

const columns = [
  { key: 'name', label: 'Artikel' },
  { key: 'shipped', label: 'Geleverd', align: 'right' as const },
  { key: 'qty', label: 'Retour', align: 'right' as const },
]

async function load(id: string): Promise<void> {
  try {
    const answer = await fetchEnterable(id)
    if (id !== props.orderId) return
    known.value = answer
    loadError.value = null
  } catch (error) {
    if (id !== props.orderId) return
    known.value = null
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
}

watch(
  () => props.orderId,
  (id) => {
    known.value = null
    open.value = false
    void load(id)
  },
  { immediate: true },
)

function start(): void {
  quantities.value = {}
  reason.value = ''
  note.value = ''
  formError.value = null
  open.value = true
}

/** The filled in pieces per line, or null when a field is not a whole number within what can come back. */
function chosen(): { line_id: string; qty: number }[] | null {
  const lines: { line_id: string; qty: number }[] = []
  for (const line of known.value?.lines ?? []) {
    const text = (quantities.value[line.line_id] ?? '').trim()
    if (text === '' || text === '0') continue
    if (!/^\d+$/.test(text) || Number(text) > line.returnable) return null
    lines.push({ line_id: line.line_id, qty: Number(text) })
  }
  return lines
}

async function submit(): Promise<void> {
  formError.value = null
  const lines = chosen()
  if (lines === null) {
    formError.value = 'Vul hele aantallen in, hoogstens wat nog retour kan.'
    return
  }
  if (lines.length === 0) {
    formError.value = 'Vul bij minstens één artikel een aantal in.'
    return
  }
  if (reason.value === '') {
    formError.value = 'Kies een reden.'
    return
  }
  const ok = await saving.run(() => enterReturn(props.orderId, { lines, reason: reason.value, note: note.value.trim() }))
  if (!ok) return
  open.value = false
  await load(props.orderId)
}
</script>

<template>
  <UiCard
    v-if="loadError || mayEnter || (known && known.returns.length > 0)"
    title="Retouren"
  >
    <template
      v-if="mayEnter && !open"
      #actions
    >
      <UiButton @click="start">
        Retour invoeren
      </UiButton>
    </template>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De retouren konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <ul
      v-if="known && known.returns.length > 0"
      class="wo-payments"
    >
      <li
        v-for="item in known.returns"
        :key="item.id"
      >
        <RouterLink :to="{ name: 'return', params: { id: item.id } }">
          {{ item.number }}
        </RouterLink>{{ ' ' }}
        <UiPill :tone="returnStatusTone(item.status)">
          {{ RETURN_STATUS_LABELS[item.status] }}
        </UiPill>
        {{ reasonLabel(item.reason) }}<template v-if="item.entered_by">
          · ingevoerd door {{ item.entered_by }}
        </template>
      </li>
    </ul>
    <p
      v-else-if="known && !open"
      class="wo-muted"
    >
      Nog geen retour. Invoeren kan altijd, ook zakelijk en ook na de bedenktijd.
    </p>

    <form
      v-if="open && known"
      class="return-entry"
      novalidate
      @submit.prevent="submit"
    >
      <UiTable
        :columns="columns"
        :rows="known.lines"
        :row-key="(line) => line.line_id"
        caption="Artikelen die retour kunnen"
      >
        <template #cell-name="{ row }">
          {{ row.name }}
          <span class="wo-sub">{{ row.code }}</span>
        </template>
        <template #cell-shipped="{ row }">
          {{ row.shipped }} {{ row.unit }}
          <span
            v-if="row.returnable < row.shipped"
            class="wo-sub"
          >nog {{ row.returnable }} mogelijk</span>
        </template>
        <template #cell-qty="{ row }">
          <UiInput
            v-model="quantities[row.line_id]"
            class="wo-qty"
            inputmode="numeric"
            autocomplete="off"
            placeholder="0"
            :aria-label="`Aantal retour van ${row.name}`"
          />
        </template>
      </UiTable>
      <UiFormGrid>
        <UiField
          v-slot="{ id, invalid }"
          label="Reden"
          :error="saving.fieldError('reason')"
        >
          <UiSelect
            :id="id"
            v-model="reason"
            :invalid="invalid"
            :options="reasonOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id, invalid }"
          class="full"
          label="Toelichting"
          :error="saving.fieldError('note')"
        >
          <UiTextarea
            :id="id"
            v-model="note"
            :invalid="invalid"
            :rows="3"
            :maxlength="1000"
          />
        </UiField>
      </UiFormGrid>
      <UiAlert
        v-if="formError ?? saving.error.value"
        tone="error"
      >
        {{ formError ?? saving.error.value }}
      </UiAlert>
      <div class="wo-actions">
        <UiButton
          type="submit"
          variant="primary"
          :busy="saving.busy.value"
        >
          Retour invoeren
        </UiButton>
        <UiButton @click="open = false">
          Annuleren
        </UiButton>
      </div>
    </form>
  </UiCard>
</template>

<style scoped>
.return-entry {
  display: grid;
  gap: 16px;
  margin-top: 12px;
}
</style>
