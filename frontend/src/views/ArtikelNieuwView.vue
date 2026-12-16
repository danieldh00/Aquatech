<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch, type Component } from 'vue'
import { useRouter } from 'vue-router'

import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { provideUnsavedGuard, useDirtyBlock } from '@/composables/useUnsavedChanges'

import {
  categoryLabels,
  archiveArticle,
  createArticle,
  deleteArticle,
  fetchCatalogue,
  proposeCode,
  restoreArticle,
  updateArticle,
  type Article,
  type ArticleInput,
  type NewArticleInput,
  type Catalogue,
  type CodeProposal,
} from '@/api/articles'
import ArticleTextarea from '@/components/articles/ArticleTextarea.vue'
import DescriptionEditor from '@/components/articles/DescriptionEditor.vue'
import ArticlePackagings from '@/components/articles/ArticlePackagings.vue'
import ArticleStockSettings from '@/components/articles/ArticleStockSettings.vue'
import ArticleSubItems from '@/components/articles/ArticleSubItems.vue'
import ArticleSuppliers from '@/components/articles/ArticleSuppliers.vue'
import CategoryQuickAdd from '@/components/articles/CategoryQuickAdd.vue'
import { inputToInt } from '@/components/articles/submit-errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { centsToInput, inputToCents, inputToFactor } from '@/utils/money'

/**
 * Artikelen > Artikel > Nieuw artikel (Melding: TAK-0082): a full page instead of a pop-up. Gegevens and Prijs are typed
 * here and saved once; after saving the page turns into the normal article screen, where suppliers, packagings,
 * pictures and the rest are filled in.
 */

const SEARCH_DELAY_MS = 300

const router = useRouter()
const catalogue = ref<Catalogue | null>(null)
const loadError = ref<string | null>(null)
const labels = computed(() => categoryLabels(catalogue.value?.categories ?? []))

/** Everything that can be typed at once; what needs an article id (suppliers, packagings, sub-articles) follows on the article screen. */
interface NewForm {
  isGroup: boolean
  kind: string
  diameter: string
  thread: string
  code: string
  name: string
  unit: string
  vatRate: string
  category: string
  ean: string
  description: string
  notes: string
  cost: string
  sale: string
  business: string
  weight: string
  transport: string
  priceMode: string
  priceFactor: string
  stockDisplay: string
  stockDisplayDays: string
  specifications: { name: string; value: string }[]
}

/** How the shop shows the stock (same choices as the article screen). */
const STOCK_DISPLAYS = [
  { value: 'auto', label: 'Automatisch (volgens voorraad)' },
  { value: 'op_voorraad', label: 'Op voorraad' },
  { value: 'met_aantal', label: 'Op voorraad met aantal' },
  { value: 'nalevering', label: 'In nalevering' },
  { value: 'niet_leverbaar', label: 'Niet leverbaar' },
  { value: 'samengesteld', label: 'Wordt samengesteld' },
]
const PRICE_MODES = [
  { value: 'vast', label: 'Vaste verkoopprijs' },
  { value: 'factor', label: 'Volgt de factor' },
]

function emptyNewForm(unit: string): NewForm {
  return { isGroup: false, kind: '', diameter: '', thread: '', code: '', name: '', unit, vatRate: '21', category: '', ean: '', description: '', notes: '', cost: '', sale: '', business: '', weight: '', transport: '', priceMode: 'vast', priceFactor: '', stockDisplay: 'auto', stockDisplayDays: '', specifications: [] }
}

const newForm = ref<NewForm>(emptyNewForm('st'))
const guard = provideUnsavedGuard()
const formBlock = useDirtyBlock('Nieuw artikel', () => newForm.value)
const newPriceErrors = ref<Record<string, string>>({})
const creating = useSubmit()
const proposal = ref<CodeProposal | null>(null)

const kindOptions = computed(() => {
  const brands = new Map((catalogue.value?.brands ?? []).map((brand) => [brand.id, brand.code]))
  return [
    { value: '', label: 'Geen soort (vrije code)' },
    ...(catalogue.value?.kinds ?? []).filter((kind) => !kind.archived).map((kind) => {
      const brand = kind.brand_id === null ? undefined : brands.get(kind.brand_id)
      return { value: kind.id, label: `${brand === undefined ? '' : `${brand}.`}${kind.code} – ${kind.name}` }
    }),
  ]
})
const unitOptions = computed(() => (catalogue.value?.units ?? []).map((unit) => ({ value: unit.name, label: unit.name })))
const vatOptions = computed(() => (catalogue.value?.vat_rates ?? [21, 9, 0]).map((rate) => ({ value: String(rate), label: `${String(rate)}%` })))
/** Articles hang on the second or third level. */
const articleCategoryOptions = computed(() => [
  { value: '', label: 'Kies een categorie' },
  ...(catalogue.value?.categories ?? []).filter((category) => category.level >= 2 && !category.archived).map((category) => ({ value: category.id, label: labels.value.get(category.id) ?? category.name })),
])

function resetNew(): void {
  newForm.value = emptyNewForm(unitOptions.value[0]?.value ?? 'st')
  newPriceErrors.value = {}
  formBlock.markClean()
  proposal.value = null
  creating.error.value = null
  creating.fieldErrors.value = {}
}

let proposalTimer: ReturnType<typeof setTimeout> | undefined

// Shows the code the server will build while kind, diameter and thread are typed.
watch(() => [newForm.value.kind, newForm.value.diameter, newForm.value.thread, newForm.value.isGroup], () => {
  clearTimeout(proposalTimer)
  const form = newForm.value
  if (form.kind === '') {
    proposal.value = null
    return
  }
  proposalTimer = setTimeout(() => {
    proposeCode({ kindId: form.kind, diameter: form.diameter, thread: form.thread, isGroup: form.isGroup })
      .then((result) => {
        proposal.value = result
      })
      .catch(() => {
        proposal.value = null
      })
  }, SEARCH_DELAY_MS)
})

/** A category made in the new-article dialog: reload the list and pick it. */
async function onCategoryCreated(id: string): Promise<void> {
  catalogue.value = await fetchCatalogue()
  newForm.value.category = id
}

/** Reads the form into a create payload; null (with the errors shown) when a price, weight or day count is not valid. */
function buildPayload(): NewArticleInput | null {
  const form = newForm.value
  newPriceErrors.value = {}
  // Bij een artikelgroep zijn prijs en gewicht verborgen: dan niet controleren.
  const cost = form.isGroup ? null : inputToCents(form.cost)
  const sale = form.isGroup ? null : inputToCents(form.sale)
  const business = form.isGroup ? null : inputToCents(form.business)
  const weight = form.isGroup ? null : inputToInt(form.weight)
  const transport = form.isGroup ? null : inputToCents(form.transport)
  const displayDays = form.stockDisplay === 'nalevering' ? inputToInt(form.stockDisplayDays) : null
  if (cost === undefined) newPriceErrors.value.cost = 'Geen geldig bedrag'
  if (sale === undefined) newPriceErrors.value.sale = 'Geen geldig bedrag'
  if (business === undefined) newPriceErrors.value.business = 'Geen geldig bedrag'
  if (weight === undefined) newPriceErrors.value.weight = 'Geen geldig aantal gram'
  if (transport === undefined) newPriceErrors.value.transport = 'Geen geldig bedrag'
  if (displayDays === undefined) newPriceErrors.value.displayDays = 'Geen geldig aantal dagen'
  if (cost === undefined || sale === undefined || business === undefined || weight === undefined || transport === undefined || displayDays === undefined) return null
  const optional = (text: string): string | null => (text.trim() === '' ? null : text.trim())
  return {
    is_group: form.isGroup,
    sub_group_id: form.kind === '' ? null : form.kind,
    diameter: form.diameter.trim() === '' ? null : form.diameter.trim(),
    thread: form.thread.trim() === '' ? null : form.thread.trim(),
    code: form.kind === '' && form.code.trim() !== '' ? form.code.trim() : null,
    name: form.name,
    unit: form.unit,
    ean: optional(form.ean),
    description: optional(form.description),
    notes: optional(form.notes),
    category_id: form.category === '' ? null : form.category,
    options: null,
    vat_rate: Number(form.vatRate),
    revenue_group: null,
    cost_price_cents: form.isGroup ? null : cost,
    transport_cost_cents: transport,
    sale_price_cents: form.isGroup ? null : sale,
    business_price_cents: form.isGroup ? null : business,
    price_mode: form.priceMode,
    price_factor: inputToFactor(form.priceFactor),
    stock_display: form.stockDisplay,
    stock_display_days: displayDays,
    weight_grams: form.isGroup ? null : weight,
    unit_content: null,
    stock_managed: !form.isGroup,
    specifications: form.specifications.filter((row) => row.name.trim() !== '' && row.value.trim() !== '').map((row) => ({ name: row.name.trim(), value: row.value.trim() })),
  }
}

/** The article made in the background so suppliers, packagings, pictures and the rest can be filled in; archived until Opslaan. */
const draft = ref<Article | null>(null)
const mediaCard = shallowRef<Component | null>(null)
void import('@/components/articles/ArticleMedia.vue').then((module) => { mediaCard.value = module.default }).catch(() => undefined)

/** Makes the draft: the same create call as Opslaan, then archived so a half-filled article never shows in the shop or the lists. */
async function startDraft(): Promise<void> {
  const payload = buildPayload()
  if (payload === null) return
  const result: { article: Article | null } = { article: null }
  const ok = await creating.run(async () => {
    const created = await createArticle(payload)
    // Known as soon as it exists, so a failed archive never leads to a second article.
    draft.value = created
    result.article = await archiveArticle(created.id)
  })
  if (ok) draft.value = result.article
}

/** A change in a block of the draft (suppliers, packagings, sub-articles) comes back as the whole article. */
function onDraftSaved(article: Article): void {
  const before = draft.value
  draft.value = article
  // The blocks can change prices on the server (preferred supplier, price factor); Opslaan must not overwrite them with stale
  // values. Only a field whose server value changed is copied, so what is typed but not yet saved stays.
  const form = newForm.value
  if (before === null || before.cost_price_cents !== article.cost_price_cents) form.cost = centsToInput(article.cost_price_cents)
  if (before === null || before.transport_cost_cents !== article.transport_cost_cents) form.transport = centsToInput(article.transport_cost_cents)
  if (before === null || before.sale_price_cents !== article.sale_price_cents) form.sale = centsToInput(article.sale_price_cents)
  if (before === null || before.business_price_cents !== article.business_price_cents) form.business = centsToInput(article.business_price_cents)
  if (before === null || before.price_mode !== article.price_mode) form.priceMode = article.price_mode
  if (before === null || before.price_factor !== article.price_factor) form.priceFactor = article.price_factor ?? ''
}

async function submitNew(): Promise<void> {
  const payload = buildPayload()
  if (payload === null) return
  const result: { id: string | null } = { id: null }
  const ok = await creating.run(async () => {
    const current = draft.value
    if (current === null) {
      result.id = (await createArticle(payload)).id
      return
    }
    // The code, kind and group are fixed once the draft exists.
    const fields: Partial<NewArticleInput> = { ...payload }
    delete fields.is_group
    delete fields.sub_group_id
    delete fields.diameter
    delete fields.thread
    delete fields.code
    await updateArticle(current.id, fields as ArticleInput)
    await restoreArticle(current.id)
    result.id = current.id
  })
  if (!ok || result.id === null) return
  catalogue.value = await fetchCatalogue().catch(() => catalogue.value)
  formBlock.markClean()
  await router.replace({ name: 'article', params: { id: result.id } })
}

/** Annuleren: a draft is removed again (when something refers to it it stays archived). */
async function cancelNew(): Promise<void> {
  const current = draft.value
  if (current !== null) {
    const removed = await creating.run(() => deleteArticle(current.id))
    // Something still refers to it: stay, so the message is read; the draft stays archived.
    if (!removed) return
  }
  formBlock.markClean()
  await router.push({ name: 'articles' })
}

const newFields = ['is_group', 'sub_group_id', 'diameter', 'thread', 'code', 'name', 'unit', 'vat_rate', 'category_id', 'ean', 'description', 'notes', 'cost_price_cents', 'sale_price_cents', 'business_price_cents', 'weight_grams', 'transport_cost_cents', 'price_mode', 'price_factor', 'stock_display', 'stock_display_days', 'specifications']
const newGeneralError = computed(() => (newFields.some((name) => creating.fieldError(name) !== undefined) ? null : creating.error.value))
onMounted(async () => {
  try {
    catalogue.value = await fetchCatalogue()
    resetNew()
  } catch {
    loadError.value = 'De gegevens konden niet worden geladen.'
  }
})
onBeforeUnmount(() => {
  clearTimeout(proposalTimer)
})
</script>

<template>
  <UiAlert
    v-if="loadError"
    tone="error"
  >
    {{ loadError }}
  </UiAlert>
  <p v-else-if="catalogue === null">
    Laden…
  </p>
  <template v-else>
    <UiPageHeader title="Nieuw artikel">
      <template #actions>
        <UiButton @click="cancelNew">
          Annuleren
        </UiButton>
        <UiButton
          variant="primary"
          type="submit"
          form="new-article-form"
          :busy="creating.busy.value"
        >
          Opslaan
        </UiButton>
          </template>
    </UiPageHeader>
    <UiCard title="Basis en prijs">
          <form
            id="new-article-form"
            novalidate
            @submit.prevent="submitNew"
          >
            <UiFormGrid>
              <label class="check full">
                <input
                  v-model="newForm.isGroup"
                  type="checkbox"
                  :disabled="draft !== null"
                >
                Artikelgroep (met subartikelen, zonder eigen voorraad)
              </label>
              <UiField
                v-slot="{ id, describedBy, invalid }"
                class="full"
                label="Soort"
                hint="Met een soort bouwt het systeem de code: MERK.SOORT.DIAMETER.DRAADMAAT."
                :error="creating.fieldError('sub_group_id')"
              >
                <UiSelect
                  :id="id"
                  v-model="newForm.kind"
                  :disabled="draft !== null"
                  :described-by="describedBy"
                  :invalid="invalid"
                  :options="kindOptions"
                />
              </UiField>
              <template v-if="newForm.kind !== ''">
                <UiField
                  v-slot="{ id, describedBy, invalid }"
                  label="Diameter"
                  :error="creating.fieldError('diameter')"
                >
                  <UiInput
                    :id="id"
                    v-model="newForm.diameter"
                    :disabled="draft !== null"
                    inputmode="numeric"
                    :described-by="describedBy"
                    :invalid="invalid"
                    autocomplete="off"
                  />
                </UiField>
                <UiField
                  v-slot="{ id, describedBy, invalid }"
                  label="Draadmaat"
                  hint="Bijvoorbeeld ¾&quot; of 1 1/4&quot;."
                  :error="creating.fieldError('thread')"
                >
                  <UiInput
                    :id="id"
                    v-model="newForm.thread"
                    :disabled="draft !== null"
                    :described-by="describedBy"
                    :invalid="invalid"
                    autocomplete="off"
                  />
                </UiField>
                <p
                  class="full proposal"
                  aria-live="polite"
                >
                  <template v-if="proposal?.code">
                    Code: <strong>{{ proposal.code }}</strong>
                    <span v-if="proposal.taken"> (al in gebruik)</span>
                  </template>
                  <template v-else-if="proposal?.error">
                    {{ proposal.error }}
                  </template>
                </p>
              </template>
              <UiField
                v-else
                v-slot="{ id, describedBy, invalid }"
                class="full"
                label="Code"
                hint="Een uitgegeven code verandert nooit."
                :error="creating.fieldError('code')"
              >
                <UiInput
                  :id="id"
                  v-model="newForm.code"
                  :disabled="draft !== null"
                  :described-by="describedBy"
                  :invalid="invalid"
                  autocomplete="off"
                />
              </UiField>
              <UiField
                v-slot="{ id, describedBy, invalid }"
                class="full"
                label="Naam"
                required
                :error="creating.fieldError('name')"
              >
                <UiInput
                  :id="id"
                  v-model="newForm.name"
                  :described-by="describedBy"
                  :invalid="invalid"
                  autocomplete="off"
                />
              </UiField>
              <UiField
                v-slot="{ id, describedBy, invalid }"
                label="Eenheid"
                required
                :error="creating.fieldError('unit')"
              >
                <UiSelect
                  :id="id"
                  v-model="newForm.unit"
                  :described-by="describedBy"
                  :invalid="invalid"
                  :options="unitOptions"
                />
              </UiField>
              <UiField
                v-slot="{ id, describedBy, invalid }"
                label="Btw"
                required
                :error="creating.fieldError('vat_rate')"
              >
                <UiSelect
                  :id="id"
                  v-model="newForm.vatRate"
                  :described-by="describedBy"
                  :invalid="invalid"
                  :options="vatOptions"
                />
              </UiField>
              <UiField
                v-slot="{ id, describedBy, invalid }"
                class="full"
                label="Categorie"
                :error="creating.fieldError('category_id')"
              >
                <UiSelect
                  :id="id"
                  v-model="newForm.category"
                  :described-by="describedBy"
                  :invalid="invalid"
                  :options="articleCategoryOptions"
                />
              </UiField>
              <CategoryQuickAdd
                v-if="catalogue"
                :categories="catalogue.categories"
                @created="onCategoryCreated"
              />
              <UiField
                v-slot="{ id, describedBy, invalid }"
                class="full"
                label="Omschrijving"
                :error="creating.fieldError('description')"
              >
                <DescriptionEditor
                  :id="id"
                  v-model="newForm.description"
                  :described-by="describedBy"
                  :invalid="invalid"
                />
              </UiField>
              <UiField
                v-slot="{ id, describedBy, invalid }"
                label="EAN"
                :error="creating.fieldError('ean')"
              >
                <UiInput
                  :id="id"
                  v-model="newForm.ean"
                  inputmode="numeric"
                  :described-by="describedBy"
                  :invalid="invalid"
                  autocomplete="off"
                />
              </UiField>
              <template v-if="!newForm.isGroup">
                <UiField
                  v-slot="{ id, describedBy, invalid }"
                  label="Gewicht (gram)"
                  :error="newPriceErrors.weight ?? creating.fieldError('weight_grams')"
                >
                  <UiInput
                    :id="id"
                    v-model="newForm.weight"
                    inputmode="numeric"
                    :described-by="describedBy"
                    :invalid="invalid"
                  />
                </UiField>
                <UiField
                  v-slot="{ id, describedBy, invalid }"
                  label="Inkoopprijs"
                  :error="newPriceErrors.cost ?? creating.fieldError('cost_price_cents')"
                >
                  <UiInput
                    :id="id"
                    v-model="newForm.cost"
                    inputmode="decimal"
                    :described-by="describedBy"
                    :invalid="invalid"
                  />
                </UiField>
                <UiField
                  v-slot="{ id, describedBy, invalid }"
                  label="Transportkosten inkoop"
                  hint="€ per eenheid, alleen intern."
                  :error="newPriceErrors.transport ?? creating.fieldError('transport_cost_cents')"
                >
                  <UiInput
                    :id="id"
                    v-model="newForm.transport"
                    inputmode="decimal"
                    :described-by="describedBy"
                    :invalid="invalid"
                  />
                </UiField>
                <UiField
                  v-slot="{ id, describedBy, invalid }"
                  label="Verkoopprijs"
                  :error="newPriceErrors.sale ?? creating.fieldError('sale_price_cents')"
                >
                  <UiInput
                    :id="id"
                    v-model="newForm.sale"
                    inputmode="decimal"
                    :described-by="describedBy"
                    :invalid="invalid"
                  />
                </UiField>
                <UiField
                  v-slot="{ id, describedBy, invalid }"
                  label="Zakelijke prijs"
                  :error="newPriceErrors.business ?? creating.fieldError('business_price_cents')"
                >
                  <UiInput
                    :id="id"
                    v-model="newForm.business"
                    inputmode="decimal"
                    :described-by="describedBy"
                    :invalid="invalid"
                  />
                </UiField>
                <UiField
                  v-slot="{ id, describedBy, invalid }"
                  label="Prijsmethode"
                  :error="creating.fieldError('price_mode')"
                >
                  <UiSelect
                    :id="id"
                    v-model="newForm.priceMode"
                    :described-by="describedBy"
                    :invalid="invalid"
                    :options="PRICE_MODES"
                  />
                </UiField>
                <UiField
                  v-slot="{ id, describedBy, invalid }"
                  label="Eigen factor"
                  hint="Leeg: de factor wordt geërfd."
                  :error="creating.fieldError('price_factor')"
                >
                  <UiInput
                    :id="id"
                    v-model="newForm.priceFactor"
                    inputmode="decimal"
                    :described-by="describedBy"
                    :invalid="invalid"
                  />
                </UiField>
              </template>
              <UiField
                v-slot="{ id, describedBy, invalid }"
                label="Voorraadweergave in de webshop"
                :error="creating.fieldError('stock_display')"
              >
                <UiSelect
                  :id="id"
                  v-model="newForm.stockDisplay"
                  :described-by="describedBy"
                  :invalid="invalid"
                  :options="STOCK_DISPLAYS"
                />
              </UiField>
              <UiField
                v-if="newForm.stockDisplay === 'nalevering'"
                v-slot="{ id, describedBy, invalid }"
                label="Levertijd bij nalevering (dagen)"
                :error="newPriceErrors.displayDays ?? creating.fieldError('stock_display_days')"
              >
                <UiInput
                  :id="id"
                  v-model="newForm.stockDisplayDays"
                  inputmode="numeric"
                  :described-by="describedBy"
                  :invalid="invalid"
                />
              </UiField>
              <div class="full specs">
                <p><strong>Specificaties</strong></p>
                <div
                  v-for="(row, index) in newForm.specifications"
                  :key="index"
                  class="spec-row"
                >
                  <UiInput
                    v-model="row.name"
                    aria-label="Naam specificatie"
                    placeholder="Naam"
                  />
                  <UiInput
                    v-model="row.value"
                    aria-label="Waarde specificatie"
                    placeholder="Waarde"
                  />
                  <UiButton @click="newForm.specifications.splice(index, 1)">
                    Verwijderen
                  </UiButton>
                </div>
                <UiButton @click="newForm.specifications.push({ name: '', value: '' })">
                  Specificatie toevoegen
                </UiButton>
              </div>
              <UiField
                v-slot="{ id, describedBy, invalid }"
                class="full"
                label="Notities"
                :error="creating.fieldError('notes')"
              >
                <ArticleTextarea
                  :id="id"
                  v-model="newForm.notes"
                  :described-by="describedBy"
                  :invalid="invalid"
                  :rows="3"
                />
              </UiField>
              <UiAlert
                v-if="newGeneralError"
                class="full"
                tone="error"
              >
                {{ newGeneralError }}
              </UiAlert>
            </UiFormGrid>
          </form>
    </UiCard>
    <UiCard
      v-if="draft === null"
      title="Leveranciers, verpakkingen, afbeelding en meer"
    >
      <p class="muted">
        Vul eerst de basis in. Daarna kun je hier direct leveranciers, verpakkingen, afbeelding en PDF's, voorraadinstellingen en subartikelen invullen, zonder eerst op Opslaan te drukken.
      </p>
      <UiButton
        :busy="creating.busy.value"
        @click="startDraft"
      >
        Verder invullen
      </UiButton>
    </UiCard>
    <template v-else>
      <UiAlert
        v-if="draft.archived"
        tone="info"
      >
        Het artikel is als concept aangemaakt en staat gearchiveerd tot je op Opslaan drukt. Code en soort liggen nu vast.
      </UiAlert>
      <UiAlert
        v-else
        tone="error"
      >
        Het artikel is aangemaakt maar kon niet als concept worden gearchiveerd en is dus al zichtbaar. Druk op Opslaan om het te houden, of op Annuleren om het te verwijderen.
      </UiAlert>
      <ArticleStockSettings
        v-if="!draft.is_group && draft.stock_managed"
        :article-id="draft.id"
      />
      <ArticlePackagings
        v-if="!draft.is_group"
        :article="draft"
        @saved="onDraftSaved"
      />
      <ArticleSuppliers
        v-if="!draft.is_group"
        :article="draft"
        :catalogue="catalogue"
        @saved="onDraftSaved"
      />
      <component
        :is="mediaCard"
        v-if="mediaCard"
        :article-id="draft.id"
        :specifications="newForm.specifications"
        @specifications="newForm.specifications = $event"
      />
      <ArticleSubItems
        v-if="draft.is_group"
        :group="draft"
        @saved="onDraftSaved"
      />
    </template>
  </template>
  <UnsavedChangesDialog
    :labels="guard.asking.value"
    @stay="guard.stay"
    @leave="guard.leave"
  />
</template>

<style scoped>
.spec-row {
  display: grid;
  grid-template-columns: 1fr 1fr auto;
  gap: 8px;
  margin-bottom: 8px;
}
@media (max-width: 600px) {
  .spec-row {
    grid-template-columns: 1fr;
  }
}
</style>
