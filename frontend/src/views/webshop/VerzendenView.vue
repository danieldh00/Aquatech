<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import {
  CARRIERS,
  centsToEuros,
  eurosToCents,
  fetchShipping,
  parseTiersText,
  saveShipping,
  tiersText,
  type Carrier,
  type ShippingCarrier,
  type ShippingSettings,
} from '@/api/webshop-settings'
import ShippingClassesCard from '@/components/webshop/ShippingClassesCard.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { inputToInt } from '@/utils/number-input'

/**
 * Beheer > Webshop > Verzenden (ADR 0123): the delivery methods (DPD, pallet, own transport) with rates per country and
 * weight, for pallet and own transport also per quantity, free delivery from an amount, the indicative lead time per
 * method, pickup and the weight of an article without a weight. As the old screen: rates as "2000=6,95; 5000=8,95".
 * Delivery comes first; pickup is never preselected in the shop.
 */

interface LeadForm {
  leadMin: string
  leadMax: string
  dayType: string
}
interface ZoneForm {
  key: number
  country: string
  name: string
  freeFrom: string
  tiers: string
  qtyTiers: string
}
interface CarrierForm extends LeadForm {
  enabled: boolean
  label: string
  zones: ZoneForm[]
}
interface ShippingForm {
  pickup: LeadForm & { enabled: boolean; label: string; note: string }
  defaultWeight: string
  carriers: Record<Carrier, CarrierForm>
}

const TITLES: Record<Carrier, string> = { dpd: 'Bezorging door DPD', pallet: 'Bezorging per pallet', eigen: 'Eigen transport' }
const DAY_TYPES = [
  { value: 'calendar', label: 'Kalenderdagen' },
  { value: 'working', label: 'Werkdagen' },
]

const form = ref<ShippingForm | null>(null)
const loadError = ref<string | null>(null)
const formError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()
let nextKey = 1
const { markClean } = useDirtyBlock('Verzending', () => form.value)

function leadForm(lead: { min: number; max: number } | null, dayType: string): LeadForm {
  return { leadMin: lead === null ? '' : String(lead.min), leadMax: lead === null ? '' : String(lead.max), dayType }
}

function carrierForm(carrier: ShippingCarrier): CarrierForm {
  return {
    enabled: carrier.enabled,
    label: carrier.label,
    ...leadForm(carrier.lead_days, carrier.day_type),
    zones: carrier.zones.map((zone) => ({
      key: nextKey++,
      country: zone.country,
      name: zone.name,
      freeFrom: zone.free_from_cents > 0 ? centsToEuros(zone.free_from_cents) : '',
      tiers: tiersText(zone.tiers.map((tier) => ({ bound: tier.up_to_grams, cents: tier.price_cents }))),
      qtyTiers: tiersText(zone.qty_tiers.map((tier) => ({ bound: tier.up_to_qty, cents: tier.price_cents }))),
    })),
  }
}

function fill(shipping: ShippingSettings): void {
  form.value = {
    pickup: { enabled: shipping.pickup.enabled, label: shipping.pickup.label, note: shipping.pickup.note, ...leadForm(shipping.pickup.lead_days, shipping.pickup.day_type) },
    defaultWeight: String(shipping.default_weight_grams),
    carriers: { dpd: carrierForm(shipping.carriers.dpd), pallet: carrierForm(shipping.carriers.pallet), eigen: carrierForm(shipping.carriers.eigen) },
  }
  markClean()
}

onMounted(async () => {
  try {
    fill(await fetchShipping())
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

/** A lead time from the form; an empty "from" means "on request". Throws a readable message when it cannot be read. */
function leadOf(lead: LeadForm, title: string): { min: number; max: number } | null {
  if (lead.leadMin.trim() === '') return null
  const min = inputToInt(lead.leadMin)
  const max = lead.leadMax.trim() === '' ? min : inputToInt(lead.leadMax)
  if (min === null || min === undefined || max === null || max === undefined || max < min || max > 365) {
    throw new Error(`${title}: vul de levertijd in hele dagen in (van 0 tot 365, tot niet kleiner dan van).`)
  }
  return { min, max }
}

function carrierPayload(key: Carrier, carrier: CarrierForm): ShippingCarrier {
  const title = TITLES[key]
  return {
    enabled: carrier.enabled,
    label: carrier.label.trim(),
    lead_days: leadOf(carrier, title),
    day_type: carrier.dayType,
    zones: carrier.zones.map((zone) => {
      const country = zone.country.trim().toUpperCase()
      if (!/^[A-Z]{2}$/.test(country)) throw new Error(`${title}: vul bij elk land een landcode van twee letters in (bijv. NL).`)
      const freeFrom = zone.freeFrom.trim() === '' ? 0 : eurosToCents(zone.freeFrom)
      const tiers = parseTiersText(zone.tiers)
      const qtyTiers = key === 'dpd' ? [] : parseTiersText(zone.qtyTiers)
      if (freeFrom === null) throw new Error(`${title} (${country}): "gratis vanaf" is geen bedrag.`)
      if (tiers === null || qtyTiers === null) throw new Error(`${title} (${country}): schrijf de tarieven als 2000=6,95; 5000=8,95.`)
      return {
        country,
        name: zone.name.trim(),
        free_from_cents: freeFrom,
        tiers: tiers.map((tier) => ({ up_to_grams: tier.bound, price_cents: tier.cents })),
        qty_tiers: qtyTiers.map((tier) => ({ up_to_qty: tier.bound, price_cents: tier.cents })),
      }
    }),
  }
}

function addZone(key: Carrier): void {
  form.value?.carriers[key].zones.push({ key: nextKey++, country: '', name: '', freeFrom: '', tiers: '', qtyTiers: '' })
}

function removeZone(key: Carrier, zoneKey: number): void {
  if (form.value === null) return
  form.value.carriers[key].zones = form.value.carriers[key].zones.filter((zone) => zone.key !== zoneKey)
}

async function submit(): Promise<void> {
  const current = form.value
  if (current === null) return
  notice.value = null
  formError.value = null
  let payload: ShippingSettings
  try {
    const weight = inputToInt(current.defaultWeight)
    if (weight === null || weight === undefined || weight > 100000) throw new Error('Vul het standaardgewicht in hele grammen in (0 tot 100.000).')
    payload = {
      pickup: { enabled: current.pickup.enabled, label: current.pickup.label.trim(), note: current.pickup.note.trim(), lead_days: leadOf(current.pickup, 'Afhalen'), day_type: current.pickup.dayType },
      default_weight_grams: weight,
      carriers: { dpd: carrierPayload('dpd', current.carriers.dpd), pallet: carrierPayload('pallet', current.carriers.pallet), eigen: carrierPayload('eigen', current.carriers.eigen) },
    }
  } catch (error) {
    formError.value = error instanceof Error ? error.message : 'De invoer klopt niet.'
    return
  }
  const ok = await saving.run(async () => {
    fill(await saveShipping(payload))
  })
  if (ok) notice.value = 'De verzendinstellingen zijn opgeslagen.'
}
</script>

<template>
  <UiPageHeader
    title="Verzenden"
    subtitle="Verzendmethodes, tarieven per land en levertijden van de webshop."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De verzendinstellingen konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <p v-else-if="form === null">
      Laden…
    </p>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="formError ?? saving.error.value"
      tone="error"
    >
      {{ formError ?? saving.error.value }}
    </UiAlert>

    <form
      v-if="form"
      class="stack"
      novalidate
      @submit.prevent="submit"
    >
      <UiCard title="Verzending">
        <p class="muted">
          Wat klanten bij het afrekenen in de keuzelijst Verzendmethode zien. Alle bedragen zijn incl. btw (21%) en komen als verzendregel op de bestelling. Afhalen in Nunspeet is gratis en staat nooit vooraf gekozen.
        </p>
        <p class="muted">
          Per bezorgmethode een regel per land: landcode, naam, gratis vanaf (leeg = nooit) en de weegklassen als <code>tot gram=prijs</code>, gescheiden door een puntkomma (bijvoorbeeld <code>2000=6,95; 5000=8,95</code>). Zwaarder dan de hoogste klasse = niet te bezorgen met die methode. Het gewicht per artikel vul je in bij Artikelen.
        </p>
        <fieldset class="carrier">
          <legend>Afhalen</legend>
        <UiFormGrid :columns="4">
          <label class="toggle full">
            <input
              v-model="form.pickup.enabled"
              type="checkbox"
              name="pickup-enabled"
            >
            <span class="toggle-label">Afhalen aanbieden</span>
          </label>
          <UiField
            v-slot="{ id, describedBy }"
            label="Naam bij het afrekenen"
          >
            <UiInput
              :id="id"
              v-model="form.pickup.label"
              :described-by="describedBy"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Levertijd van (dagen)"
            hint="Leeg = op aanvraag."
          >
            <UiInput
              :id="id"
              v-model="form.pickup.leadMin"
              :described-by="describedBy"
              inputmode="numeric"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Levertijd tot (dagen)"
          >
            <UiInput
              :id="id"
              v-model="form.pickup.leadMax"
              :described-by="describedBy"
              inputmode="numeric"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Soort dagen"
          >
            <UiSelect
              :id="id"
              v-model="form.pickup.dayType"
              :described-by="describedBy"
              :options="DAY_TYPES"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Toelichting"
            hint="Bijvoorbeeld openingstijden; staat bij de keuze."
            class="full"
          >
            <UiInput
              :id="id"
              v-model="form.pickup.note"
              :described-by="describedBy"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Gewicht per artikel zonder ingevuld gewicht (gram)"
          >
            <UiInput
              :id="id"
              v-model="form.defaultWeight"
              :described-by="describedBy"
              inputmode="numeric"
            />
          </UiField>
        </UiFormGrid>
        </fieldset>
      <fieldset
        v-for="key in CARRIERS"
        :key="key"
        class="carrier"
      >
        <legend>{{ TITLES[key] }}</legend>
        <UiFormGrid :columns="4">
          <label class="toggle full">
            <input
              v-model="form.carriers[key].enabled"
              type="checkbox"
              :name="`${key}-enabled`"
            >
            <span class="toggle-label">{{ TITLES[key] }} aanbieden</span>
          </label>
          <UiField
            v-slot="{ id, describedBy }"
            label="Naam bij het afrekenen"
          >
            <UiInput
              :id="id"
              v-model="form.carriers[key].label"
              :described-by="describedBy"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Levertijd van (dagen)"
            hint="Leeg = levertijd op aanvraag."
          >
            <UiInput
              :id="id"
              v-model="form.carriers[key].leadMin"
              :described-by="describedBy"
              inputmode="numeric"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Levertijd tot (dagen)"
          >
            <UiInput
              :id="id"
              v-model="form.carriers[key].leadMax"
              :described-by="describedBy"
              inputmode="numeric"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Soort dagen"
          >
            <UiSelect
              :id="id"
              v-model="form.carriers[key].dayType"
              :described-by="describedBy"
              :options="DAY_TYPES"
            />
          </UiField>
        </UiFormGrid>

        <p
          v-if="key !== 'dpd'"
          class="muted"
        >
          Een aantalstaffel (<code>tot aantal=prijs</code>, in de basiseenheid) gaat voor de weegklassen.
        </p>
        <p
          v-if="form.carriers[key].zones.length === 0"
          class="muted"
        >
          Nog geen landen.
        </p>
        <div
          v-for="zone in form.carriers[key].zones"
          :key="zone.key"
          class="zone"
        >
          <UiFormGrid :columns="4">
            <UiField
              v-slot="{ id, describedBy }"
              label="Landcode"
            >
              <UiInput
                :id="id"
                v-model="zone.country"
                :described-by="describedBy"
                placeholder="NL"
                autocomplete="off"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Naam"
            >
              <UiInput
                :id="id"
                v-model="zone.name"
                :described-by="describedBy"
                placeholder="Nederland"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Gratis vanaf (€)"
              hint="Leeg = nooit gratis."
            >
              <UiInput
                :id="id"
                v-model="zone.freeFrom"
                :described-by="describedBy"
                inputmode="decimal"
              />
            </UiField>
            <div class="zone__remove">
              <UiButton
                variant="ghost"
                @click="removeZone(key, zone.key)"
              >
                Land verwijderen
              </UiButton>
            </div>
            <UiField
              v-slot="{ id, describedBy }"
              label="Weegklassen"
              class="full"
            >
              <UiInput
                :id="id"
                v-model="zone.tiers"
                :described-by="describedBy"
                placeholder="2000=6,95; 5000=8,95"
                autocomplete="off"
              />
            </UiField>
            <UiField
              v-if="key !== 'dpd'"
              v-slot="{ id, describedBy }"
              label="Aantalstaffel"
              class="full"
            >
              <UiInput
                :id="id"
                v-model="zone.qtyTiers"
                :described-by="describedBy"
                placeholder="50=45; 200=80"
                autocomplete="off"
              />
            </UiField>
          </UiFormGrid>
        </div>
        <div>
          <UiButton @click="addZone(key)">
            Land toevoegen
          </UiButton>
        </div>
      </fieldset>
      </UiCard>

      <div class="actions">
        <UiButton
          type="submit"
          variant="primary"
          :busy="saving.busy.value"
        >
          Opslaan
        </UiButton>
      </div>
    </form>

    <ShippingClassesCard />
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.muted {
  color: var(--color-text-muted);
}

.carrier {
  margin: 16px 0 0;
  padding: 12px 16px 16px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius, 6px);
  min-width: 0;
}

.carrier legend {
  padding: 0 6px;
  font-weight: 600;
}

.zone {
  padding: 14px 0;
  border-bottom: 1px solid var(--color-border);
}

@media (min-width: 640px) {
  /* Line the button up with the inputs, under the labels. */
  .zone__remove {
    padding-top: 1.6rem;
  }
}

.actions {
  display: flex;
  justify-content: flex-start;
}

.toggle {
  display: flex;
  gap: 10px;
  align-items: center;
  min-height: var(--target-min);
  cursor: pointer;
}

/* 24px: minimum target size (WCAG 2.5.8), checked by the e2e layout test. */
.toggle input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.toggle-label {
  font-weight: 500;
}
</style>
