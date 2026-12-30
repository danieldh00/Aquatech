<script setup lang="ts">
import { computed } from 'vue'

import { FACTOR_SOURCES, type Article, type Composition } from '@/api/articles'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { formatCents, formatFactor } from '@/utils/money'

import type { ArticleFormState } from './article-form'
import { can } from '@/session'

/** The price card: purchase, transport, sale and business price, price method and factor, the open price proposal and the margin facts. */
defineProps<{
  article: Article
  isGroup: boolean
  transportHint?: string
  transportStatus?: string
  priceErrors: Record<string, string>
  fieldError: (field: string) => string | undefined
  /** The amounts of the parts of a composed product (Melding: TAK-0373); null while unknown. */
  amounts?: Composition | null
  busy: boolean
  actingBusy: boolean
}>()
const emit = defineEmits<{ submit: []; decide: [take: boolean] }>()
const form = defineModel<ArticleFormState>('form', { required: true })

/** The sale price is the sum of the parts plus the fixed amount. */
const byParts = computed(() => form.value.composed && form.value.priceMode === 'onderdelen')

function shown(cents: number | null | undefined): string {
  return cents === null || cents === undefined ? '–' : formatCents(cents)
}

const PRICE_MODES = [
  { value: 'vast', label: 'Vaste verkoopprijs' },
  { value: 'factor', label: 'Kostprijs × factor' },
]
</script>

<template>
  <form
    novalidate
    @submit.prevent="emit('submit')"
  >
    <UiCard title="Prijzen en prijsbepaling">
      <template v-if="!isGroup">
        <UiAlert
          v-if="article.price.proposal"
          tone="warning"
          class="proposal"
          data-testid="price-proposal"
        >
          <p>
            Kostprijs of factor gewijzigd: verkoopprijs volgens factor wordt
            <strong>{{ formatCents(article.price.proposal.proposed_cents) }}</strong>
            (nu {{ formatCents(article.price.proposal.current_cents) }}).
          </p>
          <div class="form-actions">
            <UiButton
              type="button"
              variant="primary"
              :disabled="actingBusy"
              @click="emit('decide', true)"
            >
              Overnemen
            </UiButton>
            <UiButton
              type="button"
              variant="secondary"
              :disabled="actingBusy"
              @click="emit('decide', false)"
            >
              Negeren
            </UiButton>
          </div>
        </UiAlert>
        <fieldset
          v-if="form.composed"
          class="full choice"
        >
          <legend>Verkoopprijs van dit samengestelde product</legend>
          <label>
            <input
              :checked="form.priceMode !== 'onderdelen'"
              type="radio"
              name="composition-price"
              @change="form.priceMode = 'vast'"
            >
            Zoals een normaal artikel
          </label>
          <label>
            <input
              :checked="form.priceMode === 'onderdelen'"
              type="radio"
              name="composition-price"
              @change="form.priceMode = 'onderdelen'"
            >
            Optellen uit de onderdelen
          </label>
        </fieldset>
        <UiFormGrid :columns="3">
          <UiField
            v-if="byParts && can('gegevens.artikelprijzen')"
            v-slot="{ id }"
            label="Verkoopprijs onderdelen"
          >
            <UiInput
              :id="id"
              :model-value="shown(amounts?.parts_sale_price_cents)"
              disabled
            />
          </UiField>
          <UiField
            v-if="byParts && can('gegevens.artikelprijzen')"
            v-slot="{ id, describedBy, invalid }"
            label="Vast bedrag erbij (prefab)"
            hint="Mag 0 zijn."
            :error="priceErrors.fixed ?? fieldError('composition_fixed_cents')"
          >
            <UiInput
              :id="id"
              v-model="form.fixed"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-if="byParts && can('gegevens.artikelprijzen')"
            v-slot="{ id, describedBy }"
            label="Verkoopprijs excl. btw"
            hint="Volgt de onderdelen vanzelf, ook in de webshop."
          >
            <UiInput
              :id="id"
              :model-value="shown(amounts?.total_sale_price_cents)"
              :described-by="describedBy"
              disabled
            />
          </UiField>
          <UiField
            v-if="form.composed && can('gegevens.inkoopprijzen')"
            v-slot="{ id, describedBy }"
            label="Kostprijs onderdelen"
            hint="Som van de onderdelen, altijd automatisch."
          >
            <UiInput
              :id="id"
              :model-value="shown(amounts?.parts_cost_price_cents)"
              :described-by="describedBy"
              disabled
            />
          </UiField>
          <UiField
v-if="!form.composed && can('gegevens.inkoopprijzen')"
            v-slot="{ id, describedBy, invalid }"
            label="Inkoopprijs"
            hint="Meest recent, netto."
            :error="priceErrors.cost ?? fieldError('cost_price_cents')"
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
v-if="!form.composed && can('gegevens.inkoopprijzen')"
            v-slot="{ id, describedBy, invalid }"
            label="Transportkosten inkoop"
            :hint="transportHint"
            :status="transportStatus"
            :error="priceErrors.transport ?? fieldError('transport_cost_cents')"
          >
            <UiInput
              :id="id"
              v-model="form.transport"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-if="!byParts && can('gegevens.artikelprijzen')"
            v-slot="{ id, describedBy, invalid }"
            label="Verkoopprijs"
            :error="priceErrors.sale ?? fieldError('sale_price_cents')"
          >
            <UiInput
              :id="id"
              v-model="form.sale"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-if="can('gegevens.artikelprijzen')"
            v-slot="{ id, describedBy, invalid }"
            label="Zakelijke prijs"
            :error="priceErrors.business ?? fieldError('business_price_cents')"
          >
            <UiInput
              :id="id"
              v-model="form.business"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-if="!byParts"
            v-slot="{ id, describedBy, invalid }"
            label="Prijsmethode"
            :error="fieldError('price_mode')"
          >
            <UiSelect
              :id="id"
              v-model="form.priceMode"
              :described-by="describedBy"
              :invalid="invalid"
              :options="PRICE_MODES"
            />
          </UiField>
          <UiField
v-if="!byParts && can('gegevens.inkoopprijzen')"
            v-slot="{ id, describedBy, invalid }"
            label="Eigen factor"
            hint="Leeg: de factor wordt geërfd."
            :error="fieldError('price_factor')"
          >
            <UiInput
              :id="id"
              v-model="form.priceFactor"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <div class="full checkbox">
            <UiHelp
              id="no-customer-discount-hint"
              text="Nettoartikel: geen korting uit een prijsgroep of categorieafspraak. Een opslag en een afspraak op dit artikel gelden wel."
            >
              <label>
                <input
                  v-model="form.noCustomerDiscount"
                  type="checkbox"
                  aria-describedby="no-customer-discount-hint"
                >
                Geen klantkorting
              </label>
            </UiHelp>
          </div>
        </UiFormGrid>
        <dl class="facts">
          <div v-if="can('gegevens.inkoopprijzen')">
            <dt>Kostprijs</dt>
            <dd data-testid="cost-price">
              {{ formatCents(article.price.cost_cents ?? null) }}
              <span class="muted">{{ article.composition ? '(som van de onderdelen)' : '(inkoop + transport)' }}</span>
            </dd>
          </div>
          <div v-if="can('gegevens.inkoopprijzen')">
            <dt>Geldende factor</dt>
            <dd>
              {{ formatFactor(article.price.factor) }}
              <span
                v-if="article.price.source"
                class="muted"
              >({{ FACTOR_SOURCES[article.price.source] ?? article.price.source }})</span>
            </dd>
          </div>
          <div v-if="can('gegevens.inkoopprijzen')">
            <dt>Prijs volgens factor</dt>
            <dd>{{ formatCents(article.price.factor_price_cents) }}</dd>
          </div>
          <div v-if="can('gegevens.marges')">
            <dt>Brutomarge</dt>
            <dd data-testid="margin">
              {{ article.price.margin_pct === null ? '–' : `${String(article.price.margin_pct).replace('.', ',')}%` }}
              <span
                v-if="article.price.margin_cents !== null && article.price.margin_cents !== undefined"
                class="muted"
              >· {{ formatCents(article.price.margin_cents) }} per {{ article.unit }}</span>
            </dd>
          </div>
        </dl>
      </template>
      <template v-else>
        <p class="muted">
          Een artikelgroep heeft zelf geen prijs: de prijs staat bij de subartikelen.
        </p>
        <ul class="options">
          <li
            v-for="option in article.options ?? []"
            :key="option.name"
          >
            <strong>{{ option.name }}:</strong> {{ option.values.join(', ') }}
          </li>
        </ul>
      </template>
    <div class="card-actions">
      <UiButton
        type="submit"
        variant="primary"
        :busy="busy"
      >
        Opslaan
      </UiButton>
    </div>
    </UiCard>
  </form>
</template>

<style scoped>
.card-actions {
  margin-top: 16px;
}

.checkbox label {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: var(--target-min);
}

.choice {
  margin: 0 0 16px;
  padding: 0;
  border: 0;
}

.choice label {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: var(--target-min);
}

.proposal {
  margin-bottom: 16px;
}

.proposal p {
  margin: 0 0 8px;
}

.facts {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 32px;
  margin: 16px 0 0;
}

.facts dt {
  font-size: 0.8125rem;
  color: var(--color-text-muted);
}

.facts dd {
  margin: 0;
  font-weight: 600;
}

.muted {
  color: var(--color-text-muted);
  font-weight: 400;
}

.options {
  margin: 0;
  padding-left: 20px;
}
</style>
