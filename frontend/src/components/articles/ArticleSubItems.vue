<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import { fetchArticle, regroupSubItem, renameArticle, reorderSubItems, setSubValue, type Article, type ArticleSummary } from '@/api/articles'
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
 * Card "Subartikelen" of an article group (TAK-0081): the list in display order (drag the handle, saved at once; Omhoog and
 * Omlaag in the ⋯ menu for the keyboard), the Naam and the option value of each row editable in place (TAK-0325, TAK-0157),
 * per row Kopiëren, Losmaken and Verplaatsen in the ⋯ menu (TAK-0323), "+ Bestaand artikel toevoegen" (loose articles, or another main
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

type EditField = 'name' | 'value'

/** The cell being edited (row and column), its draft text and the short feedback after saving (TAK-0157, TAK-0325). */
const editing = ref<{ id: string; field: EditField } | null>(null)
const draft = ref('')
const editError = ref<string | null>(null)
const saved = ref<{ id: string; field: EditField } | null>(null)
let editCancelled = false
let savedTimer: ReturnType<typeof setTimeout> | undefined

const isEditing = (row: SubRow, field: EditField): boolean => editing.value?.id === row.id && editing.value.field === field
const isSaved = (row: SubRow, field: EditField): boolean => saved.value?.id === row.id && saved.value.field === field
const currentText = (row: SubRow, field: EditField): string => (field === 'name' ? row.name : valuesText(row.sub_values))

async function startEdit(row: SubRow, field: EditField): Promise<void> {
  editing.value = { id: row.id, field }
  draft.value = currentText(row, field)
  editError.value = null
  editCancelled = false
  await nextTick()
  document.querySelector<HTMLInputElement>('input[data-edit-input]')?.focus()
}

/** Esc leaves the old text as it was. */
function cancelEdit(): void {
  editCancelled = true
  editing.value = null
  editError.value = null
}

/**
 * Enter or leaving the field saves, exactly as typed apart from the spaces around it; an unchanged text saves nothing. A
 * refused text (empty, double, too long) stays in the field with the message. Returns true when the cell is closed.
 */
async function commitEdit(row: SubRow, field: EditField): Promise<boolean> {
  if (editCancelled || !isEditing(row, field)) return false
  const text = draft.value.trim()
  if (text === currentText(row, field)) {
    editing.value = null
    return true
  }
  editError.value = null
  try {
    emit('saved', await (field === 'name' ? renameArticle(row.id, text) : setSubValue(row.id, text)))
    editing.value = null
    saved.value = { id: row.id, field }
    clearTimeout(savedTimer)
    savedTimer = setTimeout(() => {
      saved.value = null
    }, 2000)
    return true
  } catch (caught) {
    editError.value = caught instanceof ApiValidationError ? Object.values(caught.fieldErrors).flat().join(' ') : caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
    return false
  }
}

/** Tab in the name goes on to the option value of the same row, once the name is saved. */
async function tabToValue(row: SubRow): Promise<void> {
  if (await commitEdit(row, 'name')) await startEdit(rows.value.find((item) => item.id === row.id) ?? row, 'value')
}

/** The ⋯ menu of a row: one open at a time, closed again by an outside click, Esc or a choice. */
const menu = ref<HTMLElement | null>(null)

function closeMenus(event?: Event): void {
  for (const open of menu.value?.querySelectorAll<HTMLDetailsElement>('details[open]') ?? []) {
    if (event === undefined || !(event.target instanceof Node) || !open.contains(event.target)) open.open = false
  }
}

function closeOnEscape(event: KeyboardEvent): void {
  if (event.key === 'Escape') closeMenus()
}

onMounted(() => {
  document.addEventListener('click', closeMenus)
  document.addEventListener('keydown', closeOnEscape)
})
onBeforeUnmount(() => {
  document.removeEventListener('click', closeMenus)
  document.removeEventListener('keydown', closeOnEscape)
  clearTimeout(savedTimer)
})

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
      <div
        ref="menu"
        class="table-scroll"
      >
        <table
          class="grid sub-table"
          aria-label="Subartikelen van deze artikelgroep"
        >
          <thead>
            <tr
              @dragover="order.enterSlot(0, $event)"
              @drop="order.dropSlot(0, $event)"
            >
              <th />
              <th>Code</th>
              <th class="col-name">
                Naam
              </th>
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
              <td colspan="7">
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
              <td class="cell-handle">
                <span
                  class="handle"
                  draggable="true"
                  title="Sleep om te ordenen"
                  @dragstart="order.start(index, $event)"
                  @dragend="order.end"
                >⋮⋮</span>
              </td>
              <td
                class="cell-code"
                data-label="Code"
              >
                <RouterLink :to="{ name: 'article', params: { id: row.id } }">
                  {{ row.code }}
                </RouterLink>
              </td>
              <td
                class="col-name"
                data-label="Naam"
              >
                <UiInput
                  v-if="isEditing(row, 'name')"
                  v-model="draft"
                  data-edit-input
                  data-name-input
                  autocomplete="off"
                  :aria-label="`Naam van ${row.code}`"
                  :invalid="editError !== null"
                  @keydown.enter.prevent="commitEdit(row, 'name')"
                  @keydown.tab.prevent="tabToValue(row)"
                  @keydown.esc.prevent="cancelEdit"
                  @blur="commitEdit(row, 'name')"
                />
                <button
                  v-else
                  type="button"
                  class="value-edit name-edit"
                  :title="`Naam van ${row.code} wijzigen`"
                  @click="startEdit(row, 'name')"
                >
                  {{ row.name }}
                </button>
                <span
                  v-if="isSaved(row, 'name')"
                  class="saved"
                  role="status"
                >Opgeslagen</span>
                <span
                  v-if="isEditing(row, 'name') && editError"
                  class="value-error"
                  role="alert"
                >{{ editError }}</span>
              </td>
              <td data-label="Optiewaarde in dropdown">
                <UiInput
                  v-if="isEditing(row, 'value')"
                  v-model="draft"
                  data-edit-input
                  data-value-input
                  autocomplete="off"
                  :placeholder="OPTION_VALUE_PLACEHOLDER"
                  :aria-label="`${OPTION_VALUE_LABEL} van ${row.code}`"
                  :invalid="editError !== null"
                  @keydown.enter.prevent="commitEdit(row, 'value')"
                  @keydown.esc.prevent="cancelEdit"
                  @blur="commitEdit(row, 'value')"
                />
                <button
                  v-else
                  type="button"
                  class="value-edit"
                  :title="`${OPTION_VALUE_LABEL} van ${row.code} wijzigen`"
                  @click="startEdit(row, 'value')"
                >
                  {{ valuesText(row.sub_values) || '–' }}
                </button>
                <span
                  v-if="isSaved(row, 'value')"
                  class="saved"
                  role="status"
                >Opgeslagen</span>
                <span
                  v-if="isEditing(row, 'value') && editError"
                  class="value-error"
                  role="alert"
                >{{ editError }}</span>
              </td>
              <td
                class="num"
                data-label="Verkoopprijs"
              >
                {{ formatCents(row.sale_price_cents) }}
              </td>
              <td data-label="Status">
                <UiPill :tone="row.archived ? 'neutral' : 'success'">
                  {{ row.archived ? 'Gearchiveerd' : 'Actief' }}
                </UiPill>
              </td>
              <td class="actions">
                <details class="row-menu">
                  <summary
                    class="row-menu__button"
                    :aria-label="`Acties voor ${row.code}`"
                  >
                    ⋯
                  </summary>
                  <div
                    class="row-menu__panel"
                    @click="closeMenus()"
                  >
                    <button
                      type="button"
                      :aria-label="`${row.code} omhoog`"
                      :disabled="index === 0"
                      @click="order.move(index, index - 1)"
                    >
                      Omhoog
                    </button>
                    <button
                      type="button"
                      :aria-label="`${row.code} omlaag`"
                      :disabled="index === rows.length - 1"
                      @click="order.move(index, index + 1)"
                    >
                      Omlaag
                    </button>
                    <button
                      type="button"
                      @click="copying = row"
                    >
                      Kopiëren
                    </button>
                    <button
                      type="button"
                      @click="startMove(row)"
                    >
                      Verplaatsen
                    </button>
                    <button
                      type="button"
                      @click="detach(row)"
                    >
                      Losmaken
                    </button>
                  </div>
                </details>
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
        Sleep een rij aan het ⋮⋮-handvat om de volgorde te zetten: dit is de volgorde in de artikellijst en in de keuzelijst van de webshop.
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

/* No overflow container: it would clip the ⋯ menu of the last row. Below 900 px the rows stack instead of scrolling. */
.table-scroll {
  overflow: visible;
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
  position: relative;
  width: 1%;
  white-space: nowrap;
}

.col-name {
  min-width: 260px;
  width: 42%;
}

.row-menu {
  position: relative;
}

.row-menu__button {
  display: inline-flex;
  min-width: 36px;
  min-height: 32px;
  align-items: center;
  justify-content: center;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  cursor: pointer;
  list-style: none;
}

.row-menu__button::-webkit-details-marker {
  display: none;
}

.row-menu__panel {
  position: absolute;
  z-index: 5;
  right: 0;
  display: grid;
  min-width: 150px;
  padding: 4px;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  background: var(--color-surface);
  box-shadow: 0 6px 18px rgb(0 0 0 / 18%);
}

.row-menu__panel button {
  padding: 8px 10px;
  border: 0;
  border-radius: 6px;
  background: none;
  color: var(--color-text);
  font: inherit;
  text-align: left;
  cursor: pointer;
}

.row-menu__panel button:hover:not(:disabled) {
  background: var(--color-bg, #f1f4f9);
}

.row-menu__panel button:disabled {
  color: var(--color-text-muted);
  cursor: default;
}

.info {
  margin-left: 4px;
  color: var(--color-text-muted);
  cursor: help;
}

.value-edit {
  max-width: 100%;
  padding: 4px 8px;
  border: 1px dashed var(--color-border);
  border-radius: 6px;
  background: none;
  color: inherit;
  font: inherit;
  text-align: left;
  overflow-wrap: anywhere;
  cursor: text;
}

.value-edit:hover {
  border-color: var(--color-accent);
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
  min-height: 32px;
  margin-left: 4px;
}

.hint {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}

@media (width <= 900px) {
  .sub-table thead {
    display: none;
  }

  .sub-table,
  .sub-table tbody {
    display: block;
  }

  .sub-table tr {
    display: grid;
    grid-template-columns: auto 1fr auto;
    gap: 6px 10px;
    padding: 12px 0;
    border-bottom: 1px solid var(--color-border);
  }

  .sub-table td {
    min-width: 0;
    padding: 0;
    border: 0;
  }

  .sub-table td[data-label]:not(.cell-code, .num)::before {
    display: block;
    color: var(--color-text-muted);
    font-size: 0.75rem;
    content: attr(data-label);
  }

  .sub-table .cell-handle {
    grid-row: 1;
    grid-column: 1;
  }

  .sub-table .cell-code {
    grid-row: 1;
    grid-column: 2;
  }

  .sub-table .actions {
    grid-row: 1;
    grid-column: 3;
    width: auto;
  }

  .sub-table td:not(.cell-handle, .cell-code, .actions) {
    grid-column: 1 / -1;
    width: auto;
  }

  .sub-table .num {
    text-align: left;
  }
}
</style>
