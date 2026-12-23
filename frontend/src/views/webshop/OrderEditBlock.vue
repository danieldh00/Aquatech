<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { searchEntryArticles, type EntryArticle } from '@/api/manualOrders'
import { changeOrder, setCustomerEdit, type OrderChange, type OrderDetail } from '@/api/webshop'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatCents } from '@/utils/money'

/**
 * Changing an open order afterwards (TAK-0041): staff add articles, change quantities or remove lines. Once picking has
 * started (`edit.full` false) lines can only be added. The server recalculates the totals and the reservation and logs
 * the change; this block only collects the changes and sends them in one call.
 */

const props = defineProps<{ detail: OrderDetail }>()
const emit = defineEmits<{ changed: [] }>()

const order = computed(() => props.detail.order)
const edit = computed(() => props.detail.edit)
/** New quantity per line id, only for lines that differ from the order. */
const quantities = ref<Record<string, string>>({})
const removed = ref<Set<string>>(new Set())
const added = ref<{ code: string; name: string; qty: string }[]>([])
const sendConfirmation = ref(true)
const saving = useSubmit()
const locking = useSubmit()

const search = ref('')
const hits = ref<EntryArticle[]>([])
let searchTimer: ReturnType<typeof setTimeout> | undefined

watch(search, (value) => {
  clearTimeout(searchTimer)
  if (value.trim().length < 2) {
    hits.value = []
    return
  }
  searchTimer = setTimeout(() => {
    void searchEntryArticles(value.trim()).then((found) => {
      hits.value = found
    })
  }, 250)
})

function addArticle(hit: EntryArticle): void {
  added.value.push({ code: hit.code, name: hit.name, qty: '1' })
  search.value = ''
  hits.value = []
}

function toggleRemove(lineId: string): void {
  const next = new Set(removed.value)
  if (next.has(lineId)) next.delete(lineId)
  else next.add(lineId)
  removed.value = next
}

/** The changes of the form, in the order the server takes them. */
const changes = computed<OrderChange[]>(() => {
  const result: OrderChange[] = []
  for (const line of order.value.lines) {
    if (line.id === undefined) continue
    if (removed.value.has(line.id)) {
      result.push({ op: 'remove', line_id: line.id })
      continue
    }
    const wanted = Number.parseInt(quantities.value[line.id] ?? '', 10)
    if (Number.isFinite(wanted) && wanted > 0 && wanted !== line.qty) result.push({ op: 'qty', line_id: line.id, qty: wanted })
  }
  for (const line of added.value) {
    const qty = Number.parseInt(line.qty, 10)
    if (Number.isFinite(qty) && qty > 0) result.push({ op: 'add', code: line.code, qty })
  }
  return result
})

function reset(): void {
  quantities.value = {}
  removed.value = new Set()
  added.value = []
  search.value = ''
}

async function save(): Promise<void> {
  const ok = await saving.run(() => changeOrder(order.value.id, changes.value, sendConfirmation.value))
  if (!ok) return
  reset()
  emit('changed')
}

async function toggleCustomer(): Promise<void> {
  const ok = await locking.run(() => setCustomerEdit(order.value.id, !(edit.value?.customer_allowed ?? true)))
  if (ok) emit('changed')
}

const OP_LABELS: Record<string, string> = { add: 'toegevoegd', remove: 'verwijderd', qty: 'aantal gewijzigd' }

function summaryText(item: { op: string; code: string; name: string; qty: number; from?: number | undefined }): string {
  const label = OP_LABELS[item.op] ?? item.op
  const amount = item.op === 'qty' ? `${String(item.from ?? '')} naar ${String(item.qty)}` : String(item.qty)
  return `${item.code} ${item.name}: ${label} (${amount})`
}

function momentOf(iso: string): string {
  return new Date(iso).toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Europe/Amsterdam' })
}
</script>

<template>
  <UiCard
    v-if="edit && (edit.open || edit.changes.length > 0)"
    title="Bestelling wijzigen"
  >
    <template v-if="edit.open">
      <p class="oe-hint">
        {{ edit.paid === true ? 'De bestelling is betaald: je kunt alleen artikelen toevoegen. Het verschil gaat op een bijfactuur met onze bankgegevens.' : edit.full ? 'Je kunt artikelen toevoegen, aantallen wijzigen en regels verwijderen zolang het picken niet is begonnen.' : 'Het picken is begonnen: je kunt alleen nog artikelen toevoegen.' }}
        De voorraadreservering en de totalen worden bijgewerkt.
      </p>
      <ul class="oe-lines">
        <li
          v-for="line in order.lines"
          :key="line.id ?? line.position"
        >
          <span :class="{ 'oe-struck': line.id !== undefined && removed.has(line.id) }">{{ line.code }} {{ line.name }}</span>
          <template v-if="edit.full && line.id !== undefined">
            <input
              v-model="quantities[line.id]"
              class="oe-qty"
              type="number"
              min="1"
              :placeholder="String(line.qty)"
              :aria-label="`Nieuw aantal ${line.code}`"
              :disabled="removed.has(line.id)"
            >
            <UiButton
              :variant="removed.has(line.id) ? 'secondary' : 'danger'"
              @click="toggleRemove(line.id)"
            >
              {{ removed.has(line.id) ? 'Terugzetten' : 'Verwijderen' }}
            </UiButton>
          </template>
          <span v-else>{{ line.qty }} {{ line.unit }}</span>
        </li>
        <li
          v-for="(line, index) in added"
          :key="`new-${index}`"
        >
          <span>{{ line.code }} {{ line.name }} (nieuw)</span>
          <input
            v-model="line.qty"
            class="oe-qty"
            type="number"
            min="1"
            :aria-label="`Aantal ${line.code}`"
          >
          <UiButton @click="added.splice(index, 1)">
            Weghalen
          </UiButton>
        </li>
      </ul>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="+ Artikel toevoegen"
        hint="Zoek op code of omschrijving. De prijs is die van de klant."
      >
        <UiInput
          :id="id"
          v-model="search"
          :described-by="describedBy"
          :invalid="invalid"
          autocomplete="off"
        />
      </UiField>
      <ul
        v-if="hits.length > 0"
        class="oe-hits"
      >
        <li
          v-for="hit in hits"
          :key="hit.id"
        >
          <UiButton @click="addArticle(hit)">
            {{ hit.code }} {{ hit.name }}
          </UiButton>
        </li>
      </ul>
      <UiAlert
        v-if="saving.error.value"
        tone="error"
      >
        {{ saving.error.value }}
      </UiAlert>
      <label class="oe-check">
        <input
          v-model="sendConfirmation"
          type="checkbox"
        >
        Bevestiging mailen naar klant
      </label>
      <div class="oe-actions">
        <UiButton
          variant="primary"
          :disabled="changes.length === 0 || saving.busy.value"
          @click="save"
        >
          Wijzigingen opslaan
        </UiButton>
        <UiButton
          :disabled="locking.busy.value"
          @click="toggleCustomer"
        >
          {{ edit.customer_allowed ? 'Wijzigen door klant uitzetten' : 'Wijzigen door klant toestaan' }}
        </UiButton>
      </div>
      <UiAlert
        v-if="locking.error.value"
        tone="error"
      >
        {{ locking.error.value }}
      </UiAlert>
    </template>
    <template v-if="edit.changes.length > 0">
      <h3 class="oe-title">
        Wijzigingen
      </h3>
      <ul class="oe-log">
        <li
          v-for="(change, index) in edit.changes"
          :key="index"
        >
          <strong>{{ momentOf(change.at) }}</strong>
          {{ change.by === 'klant' ? 'door klant' : `door ${change.name}` }}:
          {{ change.summary.map(summaryText).join('; ') }}
          ({{ formatCents(change.total_before_cents) }} naar {{ formatCents(change.total_after_cents) }})
        </li>
      </ul>
    </template>
  </UiCard>
</template>

<style scoped>
.oe-hint {
  margin: 0 0 var(--space-3);
  color: var(--color-text-muted);
}

.oe-lines,
.oe-hits,
.oe-log {
  margin: 0 0 var(--space-3);
  padding: 0;
  list-style: none;
}

.oe-lines li {
  display: grid;
  grid-template-columns: 1fr 6rem auto;
  gap: var(--space-2);
  align-items: center;
  padding: var(--space-1) 0;
}

.oe-qty {
  width: 100%;
  padding: 7px 10px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
  background: var(--color-surface);
  color: var(--color-text);
}

.oe-struck {
  text-decoration: line-through;
  color: var(--color-text-muted);
}

.oe-check {
  display: flex;
  gap: var(--space-2);
  margin: var(--space-3) 0;
}

.oe-actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}

.oe-title {
  margin: var(--space-4) 0 var(--space-2);
  font-size: 1rem;
}

.oe-log li {
  padding: var(--space-1) 0;
}

@media (max-width: 640px) {
  .oe-lines li {
    grid-template-columns: 1fr;
  }
}
</style>
