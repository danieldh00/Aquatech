<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { mergeGroups } from '@/api/articleMerge'
import { fetchArticle, type Article, type ArticleSummary } from '@/api/articles'
import { ApiError, ApiValidationError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useDragOrder } from '@/composables/useDragOrder'
import { formatCents } from '@/utils/money'

import { OPTION_VALUE_INFO, OPTION_VALUE_LABEL, OPTION_VALUE_PLACEHOLDER } from './optionValue'

/**
 * Dialog "Groepen samenvoegen" (TAK-0194): two or more main products (article groups) become one. The admin chooses which
 * one stays (default: the one with the most sub-articles), sees all sub-articles with their option value, can drag them
 * into the order they should get and must fix duplicate values before merging. Codes, stock, prices and history of the
 * sub-articles stay; the other main products are archived and their webshop address redirects to the one that stays.
 */
const props = defineProps<{
  groups: readonly Pick<ArticleSummary, 'id' | 'code' | 'name'>[]
  /** The main product that stays by default; without it, the one with the most sub-articles. */
  preferredKeepId?: string
}>()
const emit = defineEmits<{ done: [message: string, groupId: string] }>()
const open = defineModel<boolean>('open', { default: false })

interface Row {
  id: string
  code: string
  name: string
  groupCode: string
  salePriceCents: number | null
  variant: string
}

const loaded = ref<Article[]>([])
const keepId = ref('')
const rows = ref<Row[]>([])
const loading = ref(false)
const busy = ref(false)
const error = ref<string | null>(null)
const serverValueError = ref<string | null>(null)

const order = useDragOrder(rows, () => undefined)

const keep = computed(() => loaded.value.find((group) => group.id === keepId.value) ?? null)

/** The first option value of a sub-article: the text of the dropdown in the shop. */
function valueOf(sub: Article['sub_items'][number]): string {
  return Object.values(sub.sub_values)[0] ?? ''
}

/** Rebuilds the list for the chosen main product: its sub-articles first, then those of the others in their order. */
function build(): void {
  const stays = loaded.value.find((group) => group.id === keepId.value)
  const ordered = stays === undefined ? loaded.value : [stays, ...loaded.value.filter((group) => group.id !== stays.id)]
  rows.value = ordered.flatMap((group) => group.sub_items.map((sub) => ({
    id: sub.id,
    code: sub.code,
    name: sub.name,
    groupCode: group.code,
    salePriceCents: sub.sale_price_cents,
    variant: valueOf(sub),
  })))
}

/** Reads the chosen main products with their sub-articles; the default is `preferredKeepId` or else the one with the most. */
async function start(): Promise<void> {
  error.value = null
  serverValueError.value = null
  loading.value = true
  loaded.value = []
  rows.value = []
  try {
    loaded.value = await Promise.all(props.groups.map((group) => fetchArticle(group.id)))
    const most = [...loaded.value].sort((left, right) => right.sub_items.length - left.sub_items.length)[0]
    const preferred = loaded.value.find((group) => group.id === props.preferredKeepId)
    keepId.value = preferred?.id ?? most?.id ?? ''
    build()
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
}

watch(open, (isOpen) => {
  if (isOpen) void start()
})

function choose(id: string): void {
  keepId.value = id
  serverValueError.value = null
  build()
}

/** The values (trimmed, lower case) that more than one sub-article has. */
const duplicates = computed(() => {
  const seen = new Map<string, number>()
  for (const row of rows.value) {
    const key = row.variant.trim().toLowerCase()
    if (key !== '') seen.set(key, (seen.get(key) ?? 0) + 1)
  }
  return new Set([...seen].filter(([, count]) => count > 1).map(([key]) => key))
})

function isDuplicate(row: Row): boolean {
  return duplicates.value.has(row.variant.trim().toLowerCase())
}

/** Why "Samenvoegen" is not possible yet, in Dutch; null when it is. */
const problem = computed(() => {
  if (keep.value === null || rows.value.length === 0) return 'Er zijn geen subartikelen om samen te voegen.'
  if (rows.value.some((row) => row.variant.trim() === '')) return 'Geef elk subartikel een optiewaarde.'
  if (duplicates.value.size > 0) return 'Een optiewaarde komt dubbel voor (rood). Geef elk subartikel een eigen waarde.'
  return null
})

const moveCount = computed(() => rows.value.filter((row) => row.groupCode !== keep.value?.code).length)

async function confirm(): Promise<void> {
  const stays = keep.value
  if (stays === null || problem.value !== null) {
    error.value = problem.value
    return
  }
  busy.value = true
  error.value = null
  serverValueError.value = null
  try {
    const result = await mergeGroups({
      keep_id: stays.id,
      group_ids: loaded.value.map((group) => group.id),
      sub_ids: rows.value.map((row) => row.id),
      values: Object.fromEntries(rows.value.map((row) => [row.id, row.variant.trim()])),
    })
    open.value = false
    const archived = result.archived.join(', ')
    emit('done', `${String(result.moved)} ${result.moved === 1 ? 'subartikel' : 'subartikelen'} toegevoegd aan ${stays.code}. ${archived} ${result.archived.length === 1 ? 'is' : 'zijn'} gearchiveerd.`, result.id)
  } catch (caught) {
    if (caught instanceof ApiValidationError) {
      serverValueError.value = (caught.fieldErrors.values ?? []).join(' ') || null
      error.value = Object.values(caught.fieldErrors).flat().join(' ')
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
    title="Groepen samenvoegen"
    wide
  >
    <p v-if="loading">
      Hoofdproducten laden…
    </p>
    <template v-else-if="loaded.length > 0">
      <h3>1. Welk hoofdproduct blijft?</h3>
      <p class="hint">
        Afbeelding en webshoptekst komen van dit hoofdproduct. De andere hoofdproducten worden gearchiveerd; hun webshopadres stuurt door naar dit hoofdproduct.
      </p>
      <div
        class="choices"
        role="radiogroup"
        aria-label="Hoofdproduct dat blijft"
      >
        <label
          v-for="group in loaded"
          :key="group.id"
        >
          <input
            type="radio"
            name="keep-group"
            :checked="group.id === keepId"
            @change="choose(group.id)"
          >
          {{ group.code }} {{ group.name }} ({{ group.sub_items.length }} {{ group.sub_items.length === 1 ? 'subartikel' : 'subartikelen' }})
        </label>
      </div>

      <h3>2. Subartikelen, optiewaarde en volgorde</h3>
      <p class="hint">
        Sleep aan het handvat of gebruik de pijlen. De volgorde geldt in de lijst en in de webshop. Een optiewaarde moet uniek zijn binnen het hoofdproduct.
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
              <th>Naam</th>
              <th>Uit</th>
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
              <th>Prijs</th>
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
              <td>{{ row.groupCode }}</td>
              <td>
                <UiInput
                  v-model="row.variant"
                  autocomplete="off"
                  :aria-label="`Optiewaarde van ${row.code}`"
                  :placeholder="OPTION_VALUE_PLACEHOLDER"
                  :invalid="isDuplicate(row)"
                />
              </td>
              <td>{{ row.salePriceCents === null ? '' : formatCents(row.salePriceCents) }}</td>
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
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <h3>3. Controle</h3>
      <p>
        {{ moveCount }} {{ moveCount === 1 ? 'subartikel gaat' : 'subartikelen gaan' }} naar {{ keep?.code }}. Codes, voorraad, prijzen, leveranciers, verpakkingen en historie blijven per subartikel ongewijzigd.
      </p>
      <UiAlert
        v-if="problem && (duplicates.size > 0 || serverValueError)"
        tone="warning"
      >
        {{ problem }}
      </UiAlert>
    </template>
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
        :disabled="loading || problem !== null"
        @click="confirm"
      >
        Samenvoegen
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

.info {
  margin-left: 4px;
  color: var(--color-text-muted);
  cursor: help;
}

.choices {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.table-scroll {
  overflow-x: auto;
}

.table-scroll :deep(.ui-input) {
  min-width: 14rem;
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
</style>
