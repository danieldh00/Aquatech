<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { createSubItem, fetchArticle, regroupSubItem, reorderSubItems, type Article, type ArticleSummary, type SubItemInput } from '@/api/articles'
import { ApiError, ApiValidationError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { useDragOrder } from '@/composables/useDragOrder'
import { useSubmit } from '@/composables/useSubmit'
import { fieldErrorText } from '@/utils/fieldErrors'
import { formatCents, inputToCents } from '@/utils/money'

import ArticlePicker from './ArticlePicker.vue'
import ArticleSubItemCopy from './ArticleSubItemCopy.vue'
import ArticleToGroupDialog from './ArticleToGroupDialog.vue'

/**
 * Card "Subartikelen" of an article group (TAK-0081): the list in display order (drag the handle or use the arrows, saved
 * at once), per row Kopiëren, Losmaken and Verplaatsen, "+ Bestaand artikel toevoegen" and the form to add a new one.
 */

const props = defineProps<{ group: Article }>()
const emit = defineEmits<{ saved: [article: Article] }>()

const form = ref<{ values: Record<string, string>; diameter: string; thread: string; name: string; code: string; cost: string; sale: string }>({ values: {}, diameter: '', thread: '', name: '', code: '', cost: '', sale: '' })
const submit = useSubmit()

type SubRow = Article['sub_items'][number]
const rows = ref<SubRow[]>([...props.group.sub_items])
const listError = ref<string | null>(null)
const addOpen = ref(false)
const copying = ref<SubRow | null>(null)
const copyOpen = computed({
  get: () => copying.value !== null,
  set: (value: boolean) => {
    if (!value) copying.value = null
  },
})
const moving = ref<SubRow | null>(null)
const moveGroup = ref<Article | null>(null)
const moveValue = ref('')
const moveAttribute = ref('')
const moveError = ref<string | null>(null)

watch(() => props.group.sub_items, (items) => {
  rows.value = [...items]
})

/** Saves the new order; on a failure the list goes back to what the server has. */
const order = useDragOrder(rows, (next) => {
  void saveOrder(next)
})

async function saveOrder(next: SubRow[]): Promise<void> {
  listError.value = null
  try {
    emit('saved', await reorderSubItems(props.group.id, next.map((row) => row.id)))
  } catch (caught) {
    rows.value = [...props.group.sub_items]
    listError.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }
}

/** "Losmaken": the sub-article becomes a loose article again, nothing else changes. */
async function detach(row: SubRow): Promise<void> {
  listError.value = null
  try {
    emit('saved', await regroupSubItem(row.id, null))
    // The answer is the loose article; the group is read again for its new list.
    emit('saved', await fetchArticle(props.group.id))
  } catch (caught) {
    listError.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }
}

function startMove(row: SubRow): void {
  moving.value = row
  moveGroup.value = null
  moveValue.value = Object.values(row.sub_values)[0] ?? ''
  moveAttribute.value = ''
  moveError.value = null
}

async function pickMoveGroup(article: ArticleSummary): Promise<void> {
  try {
    moveGroup.value = await fetchArticle(article.id)
    moveAttribute.value = moveGroup.value.options?.[0]?.name ?? 'Variant'
  } catch (caught) {
    moveError.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }
}

async function confirmMove(): Promise<void> {
  const row = moving.value
  const target = moveGroup.value
  if (row === null || target === null) {
    moveError.value = 'Kies het hoofdproduct waar het artikel naartoe gaat.'
    return
  }
  moveError.value = null
  try {
    await regroupSubItem(row.id, { group_id: target.id, attribute_name: moveAttribute.value, value: moveValue.value.trim() })
    moving.value = null
    emit('saved', await fetchArticle(props.group.id))
  } catch (caught) {
    moveError.value = caught instanceof ApiValidationError ? Object.values(caught.fieldErrors).flat().join(' ') : caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }
}

const moveOpen = computed({
  get: () => moving.value !== null,
  set: (value: boolean) => {
    if (!value) moving.value = null
  },
})

/** After "+ Bestaand artikel toevoegen": the group is read again. */
async function linked(): Promise<void> {
  emit('saved', await fetchArticle(props.group.id))
}

function reset(): void {
  const values: Record<string, string> = {}
  for (const option of props.group.options ?? []) values[option.name] = ''
  form.value = { values, diameter: '', thread: '', name: '', code: '', cost: '', sale: '' }
}

watch(() => props.group.id, reset, { immediate: true })

/** "Diameter 20 · Draad ½"" for the list. */
function valuesText(values: Record<string, string>): string {
  return Object.entries(values).map(([name, value]) => `${name} ${value}`).join(' · ')
}

const priceError = ref<string | null>(null)

/** Every refused field with its name and reason ("Maat: …"), so the message says what to fix. */
const errorText = computed(() => {
  if (priceError.value !== null) return priceError.value
  const labels: Record<string, string> = { diameter: 'Diameter', thread: 'Draadmaat', name: 'Naam', code: 'Code', cost_price_cents: 'Inkoopprijs', sale_price_cents: 'Verkoopprijs' }
  for (const option of props.group.options ?? []) labels[`values.${option.name}`] = option.name
  return fieldErrorText(submit.fieldErrors.value, labels) ?? submit.error.value
})

async function save(): Promise<void> {
  priceError.value = null
  const current = form.value
  const cost = inputToCents(current.cost)
  const sale = inputToCents(current.sale)
  if (cost === undefined || sale === undefined) {
    priceError.value = 'Geen geldig bedrag'
    return
  }
  const optional = (text: string): string | null => (text.trim() === '' ? null : text.trim())
  const input: SubItemInput = {
    values: Object.fromEntries(Object.entries(current.values).map(([name, value]) => [name, value.trim()])),
    name: optional(current.name),
    code: props.group.sub_group_id === null ? optional(current.code) : null,
    diameter: optional(current.diameter),
    thread: optional(current.thread),
    cost_price_cents: cost,
    sale_price_cents: sale,
  }
  const result: { article: Article | null } = { article: null }
  const ok = await submit.run(async () => {
    result.article = await createSubItem(props.group.id, input)
  })
  if (!ok || result.article === null) return
  reset()
  emit('saved', result.article)
}
</script>

<template>
  <UiCard title="Subartikelen">
    <div class="sub-items">
      <div class="sub-items__head">
        <UiButton @click="addOpen = true">
          + Bestaand artikel toevoegen
        </UiButton>
      </div>
      <UiAlert
        v-if="listError"
        tone="error"
      >
        {{ listError }}
      </UiAlert>
      <div class="table-scroll">
        <table
          class="grid"
          aria-label="Subartikelen van deze artikelgroep"
        >
          <thead>
            <tr>
              <th />
              <th>#</th>
              <th>Code</th>
              <th>Naam</th>
              <th>Waarden</th>
              <th class="num">
                Verkoopprijs
              </th>
              <th>Status</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr v-if="rows.length === 0">
              <td colspan="8">
                Nog geen subartikelen.
              </td>
            </tr>
            <tr
              v-for="(row, index) in rows"
              :key="row.id"
              :class="{ over: order.over.value === index }"
              @dragover="order.enter(index, $event)"
              @drop="order.drop(index, $event)"
            >
              <td>
                <span
                  class="handle"
                  draggable="true"
                  title="Sleep om te ordenen"
                  @dragstart="order.start(index, $event)"
                  @dragend="order.end"
                >⋮⋮</span>
              </td>
              <td>{{ index + 1 }}</td>
              <td>
                <RouterLink :to="{ name: 'article', params: { id: row.id } }">
                  {{ row.code }}
                </RouterLink>
              </td>
              <td>{{ row.name }}</td>
              <td>{{ valuesText(row.sub_values) }}</td>
              <td class="num">
                {{ formatCents(row.sale_price_cents) }}
              </td>
              <td>
                <UiPill :tone="row.archived ? 'neutral' : 'success'">
                  {{ row.archived ? 'Gearchiveerd' : 'Actief' }}
                </UiPill>
              </td>
              <td class="actions">
                <button
                  type="button"
                  :aria-label="`${row.code} omhoog`"
                  :disabled="index === 0"
                  @click="order.move(index, index - 1)"
                >
                  ↑
                </button>
                <button
                  type="button"
                  :aria-label="`${row.code} omlaag`"
                  :disabled="index === rows.length - 1"
                  @click="order.move(index, index + 1)"
                >
                  ↓
                </button>
                <UiButton @click="detach(row)">
                  Losmaken
                </UiButton>
                <UiButton @click="copying = row">
                  Kopiëren
                </UiButton>
                <UiButton @click="startMove(row)">
                  Verplaatsen
                </UiButton>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p class="hint">
        Sleep de rijen om de volgorde te zetten: dit is de volgorde in de artikellijst en in de keuzelijst van de webshop.
      </p>

      <ArticleSubItemCopy
        v-if="copying !== null"
        v-model:open="copyOpen"
        :group="group"
        :source="copying"
        @saved="emit('saved', $event)"
      />

      <form
        novalidate
        class="sub-items__form"
        aria-label="Subartikel toevoegen"
        @submit.prevent="save"
      >
        <h3>Subartikel toevoegen</h3>
        <UiAlert
          v-if="errorText"
          tone="error"
        >
          {{ errorText }}
        </UiAlert>
        <UiFormGrid :columns="3">
          <UiField
            v-for="option in group.options ?? []"
            :key="option.name"
            v-slot="{ id, describedBy, invalid }"
            :label="option.name"
            :hint="option.values.length > 0 ? `Bestaand: ${option.values.join(', ')}. Een nieuwe waarde mag ook.` : undefined"
            :error="submit.fieldError(`values.${option.name}`)"
          >
            <UiInput
              :id="id"
              v-model="form.values[option.name]"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-if="group.sub_group_id !== null"
            v-slot="{ id, describedBy, invalid }"
            label="Diameter"
            :error="submit.fieldError('diameter')"
          >
            <UiInput
              :id="id"
              v-model="form.diameter"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-if="group.sub_group_id !== null"
            v-slot="{ id, describedBy, invalid }"
            label="Draadmaat"
            :error="submit.fieldError('thread')"
          >
            <UiInput
              :id="id"
              v-model="form.thread"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Naam"
            hint="Leeg: de naam volgt uit de artikelgroep."
            :error="submit.fieldError('name')"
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
            v-if="group.sub_group_id === null"
            v-slot="{ id, describedBy, invalid }"
            label="Code"
            hint="Leeg laten: code wordt groepscode-waarde."
            :error="submit.fieldError('code')"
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
            label="Inkoopprijs"
            :error="submit.fieldError('cost_price_cents')"
          >
            <UiInput
              :id="id"
              v-model="form.cost"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Verkoopprijs"
            :error="submit.fieldError('sale_price_cents')"
          >
            <UiInput
              :id="id"
              v-model="form.sale"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
        </UiFormGrid>
        <div>
          <UiButton
            type="submit"
            variant="primary"
            :busy="submit.busy.value"
          >
            Subartikel toevoegen
          </UiButton>
        </div>
      </form>
    </div>
    <ArticleToGroupDialog
      v-model:open="addOpen"
      :articles="[]"
      :fixed-group="group"
      @done="linked"
    />
    <UiDialog
      v-model:open="moveOpen"
      title="Subartikel verplaatsen"
    >
      <p v-if="moving">
        {{ moving.code }} {{ moving.name }} gaat naar een ander hoofdproduct. Code, voorraad en prijzen blijven.
      </p>
      <p v-if="moveGroup">
        {{ moveGroup.code }} {{ moveGroup.name }}
      </p>
      <ArticlePicker
        kind="group"
        label="Hoofdproduct zoeken"
        :exclude-ids="[group.id]"
        @pick="pickMoveGroup"
      />
      <UiField
        v-slot="{ id, describedBy }"
        label="Variantnaam in het nieuwe hoofdproduct"
      >
        <UiInput
          :id="id"
          v-model="moveValue"
          autocomplete="off"
          :described-by="describedBy"
        />
      </UiField>
      <UiAlert
        v-if="moveError"
        tone="error"
      >
        {{ moveError }}
      </UiAlert>
      <template #actions>
        <UiButton @click="moving = null">
          Annuleren
        </UiButton>
        <UiButton
          variant="primary"
          @click="confirmMove"
        >
          Verplaatsen
        </UiButton>
      </template>
    </UiDialog>
  </UiCard>
</template>

<style scoped>
.sub-items {
  display: grid;
  gap: 20px;
}

.sub-items__form {
  display: grid;
  gap: 12px;
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
}

.sub-items__head {
  display: flex;
  justify-content: flex-end;
}

.table-scroll {
  overflow-x: auto;
}

.handle {
  cursor: grab;
  color: var(--color-text-muted);
  user-select: none;
}

.over {
  outline: 2px solid var(--color-accent);
}

.num {
  text-align: right;
}

.actions {
  white-space: nowrap;
}

.actions button:not(.ui-button) {
  margin-right: 2px;
  padding: 2px 8px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  color: var(--color-text);
  cursor: pointer;
}

.hint {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}

.sub-items__form h3 {
  margin: 0;
  font-size: 1rem;
}
</style>
