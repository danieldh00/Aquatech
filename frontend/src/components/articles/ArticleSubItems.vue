<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import { fetchArticle, regroupSubItem, reorderSubItems, setSubValue, type Article, type ArticleSummary } from '@/api/articles'
import { ApiError, ApiValidationError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { useDragOrder } from '@/composables/useDragOrder'
import { formatCents } from '@/utils/money'

import ArticleGroupsMergeDialog from './ArticleGroupsMergeDialog.vue'
import ArticlePicker from './ArticlePicker.vue'
import ArticleSubItemCopy from './ArticleSubItemCopy.vue'
import ArticleToGroupDialog from './ArticleToGroupDialog.vue'
import { OPTION_VALUE_INFO, OPTION_VALUE_LABEL, OPTION_VALUE_PLACEHOLDER } from './optionValue'

/**
 * Card "Subartikelen" of an article group (TAK-0081): the list in display order (drag the handle or use the arrows, saved
 * at once), per row Kopiëren, Losmaken and Verplaatsen, "+ Bestaand artikel toevoegen" (loose articles, or another main
 * product whose sub-articles are merged in) and "+ Nieuw subartikel" (opens the new-article screen with this group as
 * Hoofdproduct, TAK-0137).
 */

const props = defineProps<{ group: Article }>()
const emit = defineEmits<{ saved: [article: Article] }>()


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

/** After "+ Bestaand artikel toevoegen" or a merge: the group is read again. */
async function linked(): Promise<void> {
  emit('saved', await fetchArticle(props.group.id))
}

/** The other main product chosen in "+ Bestaand artikel toevoegen" to merge into this group; null when none. */
const mergeWith = ref<ArticleSummary | null>(null)
const mergeOpen = ref(false)
const mergeGroups = computed(() => (mergeWith.value === null ? [] : [{ id: props.group.id, code: props.group.code, name: props.group.name }, mergeWith.value]))

const router = useRouter()

/** After the merge: when the other main product was kept, this group is archived, so its page opens instead. */
async function merged(_message: string, keptId: string): Promise<void> {
  if (keptId === props.group.id) await linked()
  else await router.push({ name: 'article', params: { id: keptId } })
}

function startMerge(other: ArticleSummary): void {
  mergeWith.value = other
  mergeOpen.value = true
}

/** The value of a sub-article as the customer sees it in the dropdown: the values of its options joined. */
function valuesText(values: Record<string, string>): string {
  return Object.values(values).join(' · ')
}

/** The row whose value is being edited, its draft text and the short feedback after saving (TAK-0157). */
const editing = ref<string | null>(null)
const draft = ref('')
const valueError = ref<string | null>(null)
const savedId = ref<string | null>(null)
let editCancelled = false

async function startEdit(row: SubRow): Promise<void> {
  editing.value = row.id
  draft.value = valuesText(row.sub_values)
  valueError.value = null
  editCancelled = false
  await nextTick()
  document.querySelector<HTMLInputElement>('input[data-value-input]')?.focus()
}

/** Esc leaves the old value as it was. */
function cancelEdit(): void {
  editCancelled = true
  editing.value = null
  valueError.value = null
}

/** Enter or leaving the field saves; an unchanged value saves nothing. A refused value (empty, double, too long) stays in the field with the message. */
async function commitEdit(row: SubRow): Promise<void> {
  if (editCancelled || editing.value !== row.id) return
  const text = draft.value.trim()
  if (text === valuesText(row.sub_values)) {
    editing.value = null
    return
  }
  valueError.value = null
  try {
    emit('saved', await setSubValue(row.id, text))
    editing.value = null
    savedId.value = row.id
    setTimeout(() => {
      if (savedId.value === row.id) savedId.value = null
    }, 2000)
  } catch (caught) {
    valueError.value = caught instanceof ApiValidationError ? Object.values(caught.fieldErrors).flat().join(' ') : caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }
}

/** The values in the set order: what the webshop dropdown lists. */
const previewValues = computed(() => rows.value.map((row) => valuesText(row.sub_values)).filter((text) => text !== ''))
</script>

<template>
  <UiCard title="Subartikelen">
    <div class="sub-items">
      <div class="sub-items__head">
        <RouterLink
          class="ui-button ui-button--primary"
          :to="{ name: 'article', params: { id: 'nieuw' }, query: { groep: group.id } }"
        >
          + Nieuw subartikel
        </RouterLink>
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
            <tr
              @dragover="order.enterSlot(0, $event)"
              @drop="order.dropSlot(0, $event)"
            >
              <th />
              <th>#</th>
              <th>Code</th>
              <th>Naam</th>
              <th>
                {{ OPTION_VALUE_LABEL }}
                <span
                  class="info"
                  role="img"
                  tabindex="0"
                  :title="OPTION_VALUE_INFO"
                  :aria-label="OPTION_VALUE_INFO"
                >ⓘ</span>
              </th>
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
              :class="order.markOf(index)"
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
              <td>
                <UiInput
                  v-if="editing === row.id"
                  v-model="draft"
                  data-value-input
                  autocomplete="off"
                  :placeholder="OPTION_VALUE_PLACEHOLDER"
                  :aria-label="`${OPTION_VALUE_LABEL} van ${row.code}`"
                  :invalid="valueError !== null"
                  @keydown.enter.prevent="commitEdit(row)"
                  @keydown.esc.prevent="cancelEdit"
                  @blur="commitEdit(row)"
                />
                <button
                  v-else
                  type="button"
                  class="value-edit"
                  :title="`${OPTION_VALUE_LABEL} van ${row.code} wijzigen`"
                  @click="startEdit(row)"
                >
                  {{ valuesText(row.sub_values) || '–' }}
                </button>
                <span
                  v-if="savedId === row.id"
                  class="saved"
                  role="status"
                >Opgeslagen</span>
                <span
                  v-if="editing === row.id && valueError"
                  class="value-error"
                  role="alert"
                >{{ valueError }}</span>
              </td>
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
      <p
        v-if="previewValues.length > 0"
        class="hint preview"
      >
        Webshop: Variant
        <select
          aria-label="Voorbeeld van de keuzelijst in de webshop"
          class="preview__select"
        >
          <option
            v-for="text in previewValues"
            :key="text"
          >
            {{ text }}
          </option>
        </select>
      </p>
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
    </div>
    <ArticleToGroupDialog
      v-model:open="addOpen"
      :articles="[]"
      :fixed-group="group"
      @done="linked"
      @merge-group="startMerge"
    />
    <ArticleGroupsMergeDialog
      v-model:open="mergeOpen"
      :groups="mergeGroups"
      :preferred-keep-id="group.id"
      @done="merged"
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
        label="Optiewaarde in dropdown"
        :info="OPTION_VALUE_INFO"
      >
        <UiInput
          :id="id"
          v-model="moveValue"
          autocomplete="off"
          :placeholder="OPTION_VALUE_PLACEHOLDER"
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

.sub-items__head {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}

.table-scroll {
  overflow-x: auto;
}

.handle {
  cursor: grab;
  color: var(--color-text-muted);
  user-select: none;
}

.drop-before > td {
  box-shadow: inset 0 3px 0 var(--color-accent);
}

.drop-after > td {
  box-shadow: inset 0 -3px 0 var(--color-accent);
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

.info {
  margin-left: 4px;
  color: var(--color-text-muted);
  cursor: help;
}

.value-edit {
  padding: 0;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  text-align: left;
  cursor: text;
}

.value-edit:hover {
  text-decoration: underline dotted;
}

.saved {
  margin-left: 6px;
  color: var(--color-success-text, var(--color-text));
  font-size: 0.8125rem;
}

.value-error {
  display: block;
  color: var(--color-danger);
  font-size: 0.8125rem;
}

.preview__select {
  margin-left: 4px;
}

.hint {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}
</style>
