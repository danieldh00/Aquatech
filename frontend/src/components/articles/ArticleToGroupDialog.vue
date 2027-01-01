<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { mergeArticles } from '@/api/articleMerge'
import { fetchArticle, linkSubItems, type Article, type ArticleSummary } from '@/api/articles'
import { ApiError, ApiValidationError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useDragOrder } from '@/composables/useDragOrder'
import { can } from '@/session'
import { formatCents } from '@/utils/money'
import type { VariantSibling } from '@/utils/variant-names'
import { proposeGroupCode, proposeVariantNames, proposeVariantNamesLike } from '@/utils/variant-names'

import ArticlePicker from './ArticlePicker.vue'
import { OPTION_VALUE_INFO, OPTION_VALUE_LABEL, OPTION_VALUE_PLACEHOLDER } from './optionValue'

/** An article that is going under a main product. */
export interface GroupCandidate {
  id: string
  code: string
  name: string
  sale_price_cents: number | null
  /** Filled for a sub-article: it leaves that main product (TAK-0647). */
  group_id?: string | null
}

/**
 * Dialog "Onder hoofdproduct zetten" (TAK-0081): loose articles become sub-articles of a new or an existing main
 * product (article group), with an editable variant name per article (proposal: the part of the name that differs) and
 * an order set by dragging. Codes, stock, prices, suppliers, packagings and history stay with the article. With
 * `fixedGroup` the group is given (the button "+ Bestaand artikel toevoegen" on the group itself); there another main
 * product can be chosen too, whose sub-articles then move here via the "Groepen samenvoegen" dialog.
 */
const props = defineProps<{ articles: readonly GroupCandidate[]; fixedGroup?: Article | null }>()
const emit = defineEmits<{
  done: [message: string, groupId: string]
  /** With `fixedGroup`: another main product was chosen to merge into this one (TAK-0194 merge dialog). */
  mergeGroup: [group: ArticleSummary]
}>()
const open = defineModel<boolean>('open', { default: false })

interface Row extends GroupCandidate {
  variant: string
  /** The proposed variant name; a row whose variant still equals it was not edited by hand. */
  proposal: string
}

const rows = ref<Row[]>([])
const mode = ref<'new' | 'existing'>('new')
const newName = ref('')
const newCode = ref('')
const attribute = ref('Variant')
const existing = ref<Article | null>(null)
const busy = ref(false)
const error = ref<string | null>(null)
const fieldErrors = ref<Record<string, string>>({})

const order = useDragOrder(rows, () => undefined)

const target = computed<Article | null>(() => props.fixedGroup ?? (mode.value === 'existing' ? existing.value : null))
const excluded = computed(() => rows.value.map((row) => row.id))

/** Names and values of the sub-articles that already hang under the given main product, as the style to follow. */
function siblingsOf(group: Article | null | undefined, attributeName: string): VariantSibling[] {
  return (group?.sub_items ?? []).flatMap((item) => {
    const value = item.sub_values[attributeName]
    return value === undefined ? [] : [{ name: item.name, value }]
  })
}

/** Proposes variant names for the given articles, in the style of the siblings when the main product has some. */
function proposals(names: string[], group: Article | null | undefined, attributeName: string): string[] {
  const siblings = siblingsOf(group, attributeName)
  return siblings.length > 0 ? proposeVariantNamesLike(names, siblings) : proposeVariantNames(names)
}

/** Fills the table from the given articles and proposes names; called every time the dialog opens. */
function start(): void {
  const proposed = proposals(props.articles.map((article) => article.name), props.fixedGroup, props.fixedGroup?.options?.[0]?.name ?? 'Variant')
  rows.value = props.articles.map((article, index) => ({ ...article, variant: proposed[index] ?? article.name, proposal: proposed[index] ?? article.name }))
  // A new main product is made by merging, which needs the full right; linking to an existing one does not.
  mode.value = props.fixedGroup || !can('artikelen.volledig') ? 'existing' : 'new'
  newName.value = ''
  newCode.value = proposeGroupCode(props.articles.map((article) => article.code))
  existing.value = null
  attribute.value = props.fixedGroup?.options?.[0]?.name ?? 'Variant'
  error.value = null
  fieldErrors.value = {}
}

watch(open, (isOpen) => {
  if (isOpen) start()
})

/** Adds the loose articles ticked in the search to the table, with the name part that differs as proposal. */
function add(articles: ArticleSummary[]): void {
  const proposed = proposals(articles.map((article) => article.name), target.value, attribute.value.trim() || 'Variant')
  rows.value = [...rows.value, ...articles.map(({ id, code, name, sale_price_cents }, index) => ({ id, code, name, sale_price_cents, variant: proposed[index] ?? name, proposal: proposed[index] ?? name }))]
}

/** How many of the chosen articles are a sub-article now. */
const moving = computed(() => rows.value.filter((row) => row.group_id != null).length)

/** "Ander hoofdartikel samenvoegen": hands the chosen main product to the parent, which opens the merge dialog. */
function pickOtherGroup(group: ArticleSummary): void {
  open.value = false
  emit('mergeGroup', group)
}

function remove(index: number): void {
  rows.value = rows.value.filter((_, other) => other !== index)
}

async function pickGroup(article: ArticleSummary): Promise<void> {
  try {
    existing.value = await fetchArticle(article.id)
    attribute.value = existing.value.options?.[0]?.name ?? 'Variant'
    const proposed = proposals(rows.value.map((row) => row.name), existing.value, attribute.value)
    rows.value = rows.value.map((row, index) => (row.variant === row.proposal ? { ...row, variant: proposed[index] ?? row.name, proposal: proposed[index] ?? row.name } : row))
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }
}

/** Orders the rows by sale price, cheapest first; articles without a price go last. */
function sortByPrice(): void {
  rows.value = [...rows.value].sort((left, right) => (left.sale_price_cents ?? Number.MAX_SAFE_INTEGER) - (right.sale_price_cents ?? Number.MAX_SAFE_INTEGER))
}

function sortByName(): void {
  rows.value = [...rows.value].sort((left, right) => left.variant.localeCompare(right.variant, 'nl', { numeric: true }))
}

/** True when the server message about the variant names mentions this article code as a whole word. */
function isOutlined(code: string): boolean {
  const message = fieldErrors.value.values
  if (message === undefined) return false
  const escaped = code.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
  return new RegExp(`(?<![\\w-])${escaped}(?![\\w-])`).test(message)
}

const problem = computed(() => {
  if (rows.value.length === 0) return 'Kies minstens één artikel.'
  if (rows.value.some((row) => row.variant.trim() === '')) return 'Geef elk artikel een variantnaam.'
  if (target.value === null) {
    if (mode.value === 'existing') return 'Kies een bestaand hoofdproduct.'
    if (rows.value.length < 2) return 'Een nieuw hoofdproduct heeft minstens twee artikelen: kies anders een bestaand hoofdproduct.'
    if (newName.value.trim() === '' || newCode.value.trim() === '') return 'Vul de naam en de code van het nieuwe hoofdproduct in.'
  }
  return null
})

async function confirm(): Promise<void> {
  if (problem.value !== null) {
    error.value = problem.value
    return
  }
  busy.value = true
  error.value = null
  fieldErrors.value = {}
  const ids = rows.value.map((row) => row.id)
  const values = Object.fromEntries(rows.value.map((row) => [row.id, row.variant.trim()]))
  try {
    let groupId: string
    if (target.value === null) {
      groupId = (await mergeArticles({ ids, code: newCode.value.trim(), name: newName.value.trim(), attribute_name: attribute.value.trim(), values, move: moving.value > 0 })).id
    } else {
      groupId = (await linkSubItems(target.value.id, ids, attribute.value.trim(), values, moving.value > 0)).id
    }
    open.value = false
    emit('done', `${String(ids.length)} ${ids.length === 1 ? 'artikel staat' : 'artikelen staan'} onder het hoofdproduct.`, groupId)
  } catch (caught) {
    if (caught instanceof ApiValidationError) {
      fieldErrors.value = Object.fromEntries(Object.entries(caught.fieldErrors).map(([field, messages]) => [field, messages.join(' ')]))
      error.value = Object.values(fieldErrors.value).join(' ')
    } else {
      error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
    }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <UiDialog
    v-model:open="open"
    title="Onder hoofdproduct zetten"
    wide
  >
    <h3>1. Hoofdproduct</h3>
    <template v-if="fixedGroup">
      <p>{{ fixedGroup.code }} {{ fixedGroup.name }}</p>
    </template>
    <template v-else>
      <div
        v-if="can('artikelen.volledig')"
        class="modes"
      >
        <label><input
          v-model="mode"
          type="radio"
          value="new"
        > Nieuw hoofdproduct</label>
        <label><input
          v-model="mode"
          type="radio"
          value="existing"
        > Bestaand hoofdproduct</label>
      </div>
      <UiFormGrid v-if="mode === 'new'">
        <UiField
          v-slot="{ id, describedBy }"
          label="Naam"
          hint="Categorie en omschrijving komen van het eerste artikel en kun je later aanpassen."
        >
          <UiInput
            :id="id"
            v-model="newName"
            autocomplete="off"
            :described-by="describedBy"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Code"
          :error="fieldErrors.code"
        >
          <UiInput
            :id="id"
            v-model="newCode"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </UiFormGrid>
      <template v-else>
        <p v-if="existing">
          {{ existing.code }} {{ existing.name }}
        </p>
        <ArticlePicker
          kind="group"
          label="Hoofdproduct zoeken"
          @pick="pickGroup"
        />
      </template>
    </template>

    <h3>2. Subartikelen, optiewaarde en volgorde</h3>
    <p class="hint">
      Sleep aan het handvat of gebruik de pijlen. De volgorde geldt in de lijst en in de webshop.
    </p>
    <div class="table-scroll">
      <table class="grid">
        <thead>
          <tr
            @dragover="order.enterSlot(0, $event)"
            @drop="order.dropSlot(0, $event)"
          >
            <th />
            <th>#</th>
            <th>Code</th>
            <th>Huidige naam</th>
            <th>
              <UiHelp :text="OPTION_VALUE_INFO">
                {{ OPTION_VALUE_LABEL }}
              </UiHelp>
            </th>
            <th v-if="can('gegevens.artikelprijzen')">Prijs</th>
            <th />
          </tr>
        </thead>
        <tbody>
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
            <td>{{ row.code }}</td>
            <td>{{ row.name }}</td>
            <td>
              <UiInput
                v-model="row.variant"
                autocomplete="off"
                :aria-label="`Optiewaarde van ${row.code}`"
                :placeholder="OPTION_VALUE_PLACEHOLDER"
                :invalid="isOutlined(row.code)"
              />
            </td>
            <td v-if="can('gegevens.artikelprijzen')">{{ row.sale_price_cents === null ? '' : formatCents(row.sale_price_cents) }}</td>
            <td class="moves">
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
              <button
                type="button"
                :aria-label="`${row.code} weghalen`"
                @click="remove(index)"
              >
                ×
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <div class="sorts">
      <UiButton @click="sortByPrice">
        Sorteer op prijs
      </UiButton>
      <UiButton @click="sortByName">
        Sorteer op naam
      </UiButton>
    </div>
    <ArticlePicker
      kind="loose"
      label="Nog een los artikel toevoegen"
      :exclude-ids="excluded"
      multiple
      @pick-many="add"
    />
    <template v-if="fixedGroup && can('artikelen.volledig')">
      <p class="hint">
        Staan de subartikelen onder een ander hoofdartikel? Kies dat hoofdartikel: al zijn subartikelen komen hieronder en het andere hoofdartikel wordt gearchiveerd.
      </p>
      <ArticlePicker
        kind="group"
        label="Ander hoofdartikel samenvoegen"
        :exclude-ids="[fixedGroup.id]"
        @pick="pickOtherGroup"
      />
    </template>

    <h3>3. Controle</h3>
    <UiAlert
      v-if="moving > 0"
      tone="warning"
    >
      {{ moving === 1 ? '1 artikel is nu subartikel van een ander hoofdproduct en gaat daar weg.' : `${String(moving)} artikelen zijn nu subartikel van een ander hoofdproduct en gaan daar weg.` }}
    </UiAlert>
    <p>
      {{ rows.length }} {{ rows.length === 1 ? 'artikel wordt subartikel' : 'artikelen worden subartikel' }}. Codes, voorraad, prijzen, leveranciers, verpakkingen en historie blijven per artikel ongewijzigd. Een subartikel volgt categorie, eenheid en btw van het hoofdproduct.
    </p>
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>
    <template #actions>
      <UiButton @click="open = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        :busy="busy"
        @click="confirm"
      >
        Onder hoofdproduct zetten
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
h3 {
  margin: 16px 0 8px;
  font-size: 1rem;
}

.hint {
  color: var(--color-text-muted);
}

.modes {
  display: flex;
  gap: 16px;
  margin-bottom: 8px;
}

.table-scroll {
  overflow-x: auto;
}

.table-scroll :deep(.ui-input) {
  min-width: 20rem;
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

.moves {
  white-space: nowrap;
}

.moves button {
  margin-right: 2px;
  padding: 2px 8px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  color: var(--color-text);
  cursor: pointer;
}

.sorts {
  display: flex;
  gap: 8px;
  margin: 8px 0;
}
</style>
