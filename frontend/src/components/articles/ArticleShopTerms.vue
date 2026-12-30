<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchArticleTerms, suggestSeo, updateArticleTerms, type ArticleTerms, type ArticleTermsInput, type SeoSuggestion } from '@/api/articleTerms'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { centsToInput, inputToCents } from '@/utils/money'
import { rowKey } from '@/utils/row-key'

import { seoAdvice, type ArticleSeoInput } from './article-seo'
import ArticleSeoPanel, { type SeoTake } from './ArticleSeoPanel.vue'

/**
 * Cards "Webshop" and "Tijdelijke prijsaanpassing" of an article (one state, one save) (ADR 0045, Melding: TAK-0013): in the shop or not, the temporary price change for
 * private customers (lower or raise, percentage or fixed amount excluding VAT, optional first and last day) and the
 * wholesale pack size, minimum and price tiers (Melding: TAK-0075; discount_bp on the wire, % on screen). The sale price
 * itself never changes; the server applies the change only within the period.
 * A main product (`isGroup`) has a page of its own in the shop but no price, so it only gets the part for search engines.
 */

const props = withDefaults(defineProps<{
  articleId: string
  isGroup?: boolean
  /** Name, product text and picture as they are on the screen now, and the known brands: for the SEO suggestions. */
  name?: string
  description?: string
  hasImage?: boolean | null
  brandNames?: readonly string[]
}>(), { isGroup: false, name: '', description: '', hasImage: null, brandNames: () => [] })
/** A proposed product text that is taken over: its field stands in another card with its own save. */
const emit = defineEmits<{ text: [value: string] }>()

const DIRECTIONS = [
  { value: 'omlaag', label: 'Verlagen (actie)' },
  { value: 'omhoog', label: 'Verhogen' },
]
const KINDS = [
  { value: 'pct', label: 'Percentage (%)' },
  { value: 'amount', label: 'Vast bedrag (€, excl. btw)' },
]
const STATUS_TONES = { gepland: 'info', actief: 'success', verlopen: 'neutral' } as const

const loaded = ref<ArticleTerms | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const valueError = ref<string | null>(null)
const published = ref(false)
const brand = ref('')
const seoTitle = ref('')
const seoDescription = ref('')
const keywords = ref('')
const direction = ref<'omlaag' | 'omhoog'>('omlaag')
const kind = ref<'pct' | 'amount'>('pct')
const value = ref('')
const from = ref('')
const until = ref('')
const packSize = ref('1')
const minQty = ref('1')
const MAX_TIERS = 5
const MAX_TIER_PCT_BP = 9000
const tiers = ref<{ qty: string; pct: string }[]>([])
const tierError = ref<string | null>(null)
const block = useDirtyBlock('Webshop', () => [published.value, brand.value, seoTitle.value, seoDescription.value, keywords.value, direction.value, kind.value, value.value, from.value, until.value, packSize.value, minQty.value, tiers.value])
const saving = useSubmit()
const suggesting = useSubmit()
const suggestion = ref<SeoSuggestion | null>(null)

/** Fills the form from what the server sent. Percentages are basis points, amounts cents: both show with two decimals. */
function fill(terms: ArticleTerms): void {
  loaded.value = terms
  published.value = terms.published
  brand.value = terms.brand ?? ''
  seoTitle.value = terms.seo_title ?? ''
  seoDescription.value = terms.seo_description ?? ''
  keywords.value = terms.keywords ?? ''
  const promo = terms.promo
  direction.value = promo !== null && promo.value > 0 ? 'omhoog' : 'omlaag'
  kind.value = promo?.kind ?? 'pct'
  value.value = promo === null ? '' : centsToInput(Math.abs(promo.value)).replace(/,00$/, '')
  from.value = promo?.from ?? ''
  until.value = promo?.until ?? ''
  packSize.value = String(terms.pack_size)
  minQty.value = String(terms.min_qty)
  tiers.value = terms.price_tiers.map((tier) => ({ qty: String(tier.min_qty), pct: centsToInput(tier.discount_bp).replace(/,00$/, '') }))
  block.markClean()
}

/** Adds an empty tier row (at most MAX_TIERS, like the server). */
function addTier(): void {
  if (tiers.value.length < MAX_TIERS) tiers.value.push({ qty: '', pct: '' })
}

/** Removes one tier row; saving then removes it from the article. */
function removeTier(index: number): void {
  tiers.value.splice(index, 1)
}

/** The tiers as the API wants them, or a Dutch message when a row is unreadable or breaks a rule. */
function tiersInput(): { value: ArticleTermsInput['price_tiers'] } | { error: string } {
  const result: ArticleTermsInput['price_tiers'] = []
  const seen = new Set<number>()
  for (const [index, row] of tiers.value.entries()) {
    const label = `Staffel ${String(index + 1)}`
    const qty = /^\d+$/.test(row.qty.trim()) ? Number(row.qty.trim()) : 0
    const bp = inputToCents(row.pct)
    if (qty < 2) return { error: `${label}: vul een aantal van minimaal 2 in.` }
    if (seen.has(qty)) return { error: `${label}: dit aantal komt twee keer voor.` }
    if (bp === null || bp === undefined || bp <= 0 || bp > MAX_TIER_PCT_BP) return { error: `${label}: vul een korting boven 0 en hoogstens ${String(MAX_TIER_PCT_BP / 100)}% in.` }
    seen.add(qty)
    result.push({ min_qty: qty, discount_bp: bp })
  }
  return { value: result }
}

watch(
  () => props.articleId,
  async (id) => {
    loadError.value = null
    notice.value = null
    suggestion.value = null
    try {
      fill(await fetchArticleTerms(id))
    } catch (error) {
      loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
    }
  },
  { immediate: true },
)

const status = computed(() => loaded.value?.promo?.status ?? null)

/** The promo as the API wants it: signed whole basis points or cents; null for an empty value. Undefined when unreadable. */
function promoInput(): ArticleTermsInput['promo'] | undefined {
  const amount = inputToCents(value.value)
  if (amount === null) return null
  if (amount === undefined || amount === 0) return undefined
  return {
    kind: kind.value,
    value: direction.value === 'omlaag' ? -amount : amount,
    from: from.value === '' ? null : from.value,
    until: until.value === '' ? null : until.value,
  }
}

async function save(): Promise<void> {
  notice.value = null
  valueError.value = null
  tierError.value = null
  const current = loaded.value
  if (current === null) return
  const promo = promoInput()
  if (promo === undefined) {
    valueError.value = 'Vul een getal groter dan 0 in, met hoogstens twee decimalen.'
    return
  }
  const parsedTiers = tiersInput()
  if ('error' in parsedTiers) {
    tierError.value = parsedTiers.error
    return
  }
  const input: ArticleTermsInput = {
    published: published.value,
    brand: brand.value.trim(),
    seo_title: seoTitle.value.trim(),
    seo_description: seoDescription.value.trim(),
    keywords: keywords.value.trim(),
    promo,
    pack_size: Number(packSize.value) || 1,
    min_qty: Number(minQty.value) || 1,
    price_tiers: parsedTiers.value,
  }
  const result: { saved: ArticleTerms | null } = { saved: null }
  const ok = await saving.run(async () => {
    result.saved = await updateArticleTerms(props.articleId, input)
  })
  if (!ok || result.saved === null) return
  fill(result.saved)
  saves.value += 1
  notice.value = 'De webshopinstellingen zijn opgeslagen.'
}

const seoInput = computed<ArticleSeoInput>(() => ({
  name: props.name, brand: brand.value, seoTitle: seoTitle.value, seoDescription: seoDescription.value, description: props.description,
  hasImage: props.hasImage, brandNames: props.brandNames, inherited: loaded.value?.inherited ?? null,
}))
/** How often this card was saved, so the panel stops saying that a taken over proposal is not saved yet. */
const saves = ref(0)
const adviceCount = computed(() => seoAdvice(seoInput.value).length)
/** Asks the AI for a proposal; it stands next to the fields and changes nothing until "Overnemen". */
async function suggest(): Promise<void> {
  notice.value = null
  const id = props.articleId
  await suggesting.run(async () => {
    const made = await suggestSeo(id)
    if (id === props.articleId) suggestion.value = made
  })
}

/** Takes one proposed value over into its field; saving stays a separate click. */
function take(field: SeoTake, text: string): void {
  if (field === 'title') seoTitle.value = text
  else if (field === 'description') seoDescription.value = text
  else if (field === 'brand') brand.value = text
  else if (field === 'keywords') keywords.value = text
  else emit('text', text)
}

/** Clears the promo fields; saving then removes the change. */
function clearPromo(): void {
  value.value = ''
  from.value = ''
  until.value = ''
}
</script>

<template>
  <UiCard
    v-if="loadError"
    title="Webshop"
  >
    <UiAlert tone="error">
      De webshopinstellingen konden niet worden geladen: {{ loadError }}
    </UiAlert>
  </UiCard>
  <form
    v-else-if="loaded"
    class="terms"
    novalidate
    @submit.prevent="save"
  >
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="saving.error.value && Object.keys(saving.fieldErrors.value).length === 0"
      tone="error"
    >
      {{ saving.error.value }}
    </UiAlert>
    <UiCard title="Webshop">
      <template
        v-if="adviceCount > 0"
        #actions
      >
        <UiPill tone="warning">
          {{ adviceCount }} SEO-{{ adviceCount === 1 ? 'suggestie' : 'suggesties' }}
        </UiPill>
      </template>
      <div
        v-if="!isGroup"
        class="checkbox"
      >
        <label>
          <input
            v-model="published"
            type="checkbox"
          >
          In de webshop
        </label>
      </div>

      <h3 class="subtitle">
        Merk en zoekmachines
      </h3>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Merk"
          :error="saving.fieldError('brand')"
        >
          <UiInput
            :id="id"
            v-model="brand"
            maxlength="60"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Titel voor zoekmachines"
          hint="Hoogstens 70 tekens, liefst tot 60. Leeg: de artikelnaam."
          :error="saving.fieldError('seo_title')"
        >
          <UiInput
            :id="id"
            v-model="seoTitle"
            maxlength="70"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Omschrijving voor zoekmachines"
          hint="Hoogstens 160 tekens."
          :error="saving.fieldError('seo_description')"
        >
          <UiInput
            :id="id"
            v-model="seoDescription"
            maxlength="160"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Zoekwoorden"
          hint="Komma's ertussen, bijvoorbeeld synonymen en veelgemaakte spelfouten. Klanten zien ze nergens; de zoekbalk van de webshop vindt het artikel er wel mee."
          :error="saving.fieldError('keywords')"
        >
          <UiInput
            :id="id"
            v-model="keywords"
            maxlength="500"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </UiFormGrid>
      <ArticleSeoPanel
        :input="seoInput"
        :keywords="keywords"
        :suggestion="suggestion"
        :saves="saves"
        :busy="suggesting.busy.value"
        :error="suggesting.error.value"
        @suggest="suggest"
        @take="take"
      />

      <template v-if="!isGroup">
      <h3 class="subtitle">
        Groothandel
      </h3>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Bestellen per"
          :error="saving.fieldError('pack_size')"
        >
          <UiInput
            :id="id"
            v-model="packSize"
            inputmode="numeric"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Minimale afname"
          :error="saving.fieldError('min_qty')"
        >
          <UiInput
            :id="id"
            v-model="minQty"
            inputmode="numeric"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </UiFormGrid>

      <UiHelp
        class="subtitle"
        text="Vanaf dit aantal krijgt een groothandelsklant deze korting. De hoogste van staffel, klantkorting en categoriekorting telt."
      >
        <h3>Staffelkorting</h3>
      </UiHelp>
      <UiAlert
        v-if="tierError ?? saving.fieldError('price_tiers')"
        tone="error"
      >
        {{ tierError ?? saving.fieldError('price_tiers') }}
      </UiAlert>
      <div
        v-for="(row, index) in tiers"
        :key="rowKey(row)"
        class="tier"
      >
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Vanaf aantal"
          :error="saving.fieldError(`price_tiers.${String(index)}.min_qty`)"
        >
          <UiInput
            :id="id"
            v-model="row.qty"
            inputmode="numeric"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Korting (%)"
          :error="saving.fieldError(`price_tiers.${String(index)}.discount_bp`)"
        >
          <UiInput
            :id="id"
            v-model="row.pct"
            inputmode="decimal"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiButton
          variant="danger"
          type="button"
          @click="removeTier(index)"
        >
          Verwijderen
        </UiButton>
      </div>
      </template>
      <div class="actions">
        <UiButton
          v-if="!isGroup && tiers.length < MAX_TIERS"
          type="button"
          @click="addTier"
        >
          Staffel toevoegen
        </UiButton>
        <UiButton
          variant="primary"
          type="submit"
          :busy="saving.busy.value"
        >
          Webshop opslaan
        </UiButton>
      </div>
    </UiCard>

    <UiCard
      v-if="!isGroup"
      title="Tijdelijke prijsaanpassing"
      help="De verkoopprijs blijft de basis. De aanpassing geldt alleen voor particulieren en gaat vanzelf in en uit. Zakelijke klanten krijgen hun korting over de gewone prijs en betalen nooit meer dan de actieprijs."
    >
      <p
        v-if="status"
        class="status"
      >
        <UiPill :tone="STATUS_TONES[status]">
          {{ status }}
        </UiPill>
      </p>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Richting"
        >
          <UiSelect
            :id="id"
            v-model="direction"
            :options="DIRECTIONS"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Soort"
          :error="saving.fieldError('promo.kind')"
        >
          <UiSelect
            :id="id"
            v-model="kind"
            :options="KINDS"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Waarde"
          hint="Leeg: geen tijdelijke aanpassing."
          :error="valueError ?? saving.fieldError('promo.value')"
        >
          <UiInput
            :id="id"
            v-model="value"
            inputmode="decimal"
            placeholder="geen aanpassing"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Startdatum"
          hint="Leeg: direct."
          :error="saving.fieldError('promo.from')"
        >
          <UiInput
            :id="id"
            v-model="from"
            type="date"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Einddatum"
          hint="Leeg: tot je hem weghaalt. De einddatum telt mee."
          :error="saving.fieldError('promo.until')"
        >
          <UiInput
            :id="id"
            v-model="until"
            type="date"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </UiFormGrid>

      <div class="actions">
        <UiButton
          type="button"
          @click="clearPromo"
        >
          Aanpassing weghalen
        </UiButton>
        <UiButton
          variant="primary"
          type="submit"
          :busy="saving.busy.value"
        >
          Aanpassing opslaan
        </UiButton>
      </div>
    </UiCard>
  </form>
</template>

<style scoped>
.terms {
  display: grid;
  gap: 16px;
}

.status {
  margin: 0 0 8px;
}

.checkbox label {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: var(--target-min);
}

.subtitle {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 16px 0 8px;
  font-size: 1rem;
}

.muted {
  margin: 8px 0 0;
  color: var(--color-text-muted);
}

.tier {
  display: grid;
  grid-template-columns: 1fr 1fr auto;
  align-items: end;
  gap: 8px;
  margin-top: 8px;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 12px;
}
</style>
