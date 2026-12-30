<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { goLinkPreload, saveGoLink, testGoLink, type GoLink, type GoLinkInput } from '@/api/goExpress'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { inputToScaled, UNREADABLE_NUMBER } from '@/utils/number-input'

import { useSupplierOptions } from '../inkoop/supplier-options'

/**
 * Beheer > Koppelingen > GO! Express (TAK-0035): account, which carrier is GO!, the default service and pickup window,
 * our own address and the size and weight limits per collo per service (in cm and kg on screen, mm and grams in the
 * API). An empty limit is not checked. The password is never shown; leave it empty to keep the stored one.
 */

/** One service row as the form edits it: limits as text in cm and kg. */
interface ServiceRow {
  key: string
  label: string
  code: string
  girthCm: string
  lengthCm: string
  weightKg: string
  palletKg: string
}

type FormState = Omit<GoLinkInput, 'services'> & { services: ServiceRow[] }

const form = ref<FormState | null>(null)
const status = ref<GoLink | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()
const testing = useSubmit()
const suppliers = useSupplierOptions()

const toText = (value: number | null, per: number): string => (value === null ? '' : String(value / per).replace('.', ','))

function fill(link: GoLink): void {
  status.value = link
  form.value = {
    enabled: link.enabled,
    test: link.test,
    username: link.username,
    password: '',
    customer_id: link.customer_id,
    responsible_station: link.responsible_station,
    supplier_id: link.supplier_id,
    default_service: link.default_service,
    pickup_from: link.pickup_from,
    pickup_to: link.pickup_to,
    address: { ...link.address },
    services: link.services.map((service) => ({
      key: service.key,
      label: service.label,
      code: service.code,
      girthCm: toText(service.max_girth_mm, 10),
      lengthCm: toText(service.max_length_mm, 10),
      weightKg: toText(service.max_weight_grams, 1000),
      palletKg: toText(service.max_pallet_weight_grams, 1000),
    })),
  }
}

onMounted(async () => {
  try {
    const [link] = await Promise.all([goLinkPreload.take(), suppliers.load()])
    fill(link)
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})

const stateText = computed(() => {
  const link = status.value
  if (link === null) return ''
  if (link.ready) {
    return link.test
      ? 'Actief in testmodus: zendingen gaan naar de testomgeving van GO! en worden niet opgehaald.'
      : 'Actief: transportopdrachten met GO! kunnen worden aangemeld.'
  }
  if (link.enabled) return `Aan, maar nog niet klaar. Vul nog in: ${link.missing.join(', ')}.`
  return 'Uit: transportopdrachten gaan niet naar GO!.'
})

const supplierOptions = computed(() => [{ value: '', label: 'Kies de transporteur die GO! is' }, ...suppliers.options.value])
const serviceOptions = computed(() => (form.value?.services ?? []).map((service) => ({ value: service.key, label: service.label })))

const supplierId = computed({
  get: () => form.value?.supplier_id ?? '',
  set: (value: string) => {
    if (form.value !== null) form.value.supplier_id = value === '' ? null : value
  },
})

function setSwitch(key: 'enabled' | 'test', event: Event): void {
  if (form.value !== null) form.value = { ...form.value, [key]: (event.target as HTMLInputElement).checked }
}

async function submit(): Promise<void> {
  const current = form.value
  if (current === null) return
  notice.value = null
  // Text in cm or kg to whole mm or grams; empty or 0 means no limit, an unreadable limit is never dropped silently.
  const problems: Record<string, string> = {}
  const limit = (text: string, per: number, field: string): number | null => {
    if (/^0+([.,]0*)?$/.test(text.trim())) return null
    const value = inputToScaled(text, per)
    if (value === undefined) problems[field] = UNREADABLE_NUMBER
    return value ?? null
  }
  const input: GoLinkInput = {
    ...current,
    services: current.services.map((service, index) => ({
      key: service.key,
      code: service.code,
      max_girth_mm: limit(service.girthCm, 10, `services.${String(index)}.max_girth_mm`),
      max_length_mm: limit(service.lengthCm, 10, `services.${String(index)}.max_length_mm`),
      max_weight_grams: limit(service.weightKg, 1000, `services.${String(index)}.max_weight_grams`),
      max_pallet_weight_grams: limit(service.palletKg, 1000, `services.${String(index)}.max_pallet_weight_grams`),
    })),
  }
  if (saving.refuse(problems)) return
  const ok = await saving.run(async () => {
    fill(await saveGoLink(input))
  })
  if (ok) notice.value = 'De GO!-koppeling is opgeslagen.'
}

async function check(): Promise<void> {
  notice.value = null
  await testing.run(async () => {
    const answer = await testGoLink()
    notice.value = `Inloggen bij GO! lukt${answer.test ? ' (testomgeving)' : ''}.`
  })
}
</script>

<template>
  <UiPageHeader title="GO! Express" />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De koppeling kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <p v-else-if="loading">
      Laden…
    </p>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="saving.error.value || testing.error.value"
      tone="error"
    >
      {{ saving.error.value ?? testing.error.value }}
    </UiAlert>

    <form
      v-if="form !== null && status !== null"
      class="stack"
      novalidate
      @submit.prevent="submit"
    >
      <UiCard title="Koppeling met GO! Express">
        <p class="muted">
          Met deze koppeling meld je een transportopdracht met GO! direct aan vanuit de zending: GO! geeft het
          vrachtbriefnummer en het label terug. De inloggegevens, het klantnummer en het station krijg je van GO!.
        </p>
        <p :class="['state', { 'state--ok': status.ready && !status.test }]">
          {{ stateText }}
        </p>
        <UiFormGrid :columns="3">
          <label class="toggle full">
            <input
              type="checkbox"
              name="enabled"
              :checked="form.enabled"
              @change="setSwitch('enabled', $event)"
            >
            <span class="toggle-label">Aanmelden bij GO! aanzetten</span>
          </label>
          <label class="toggle full">
            <input
              type="checkbox"
              name="test"
              :checked="form.test"
              @change="setSwitch('test', $event)"
            >
            <span class="toggle-label">Testmodus: zendingen gaan naar de testomgeving van GO!</span>
          </label>
          <UiField
            v-slot="{ id, describedBy }"
            label="Gebruikersnaam"
            :error="saving.fieldError('username')"
          >
            <UiInput
              :id="id"
              v-model="form.username"
              :described-by="describedBy"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Wachtwoord"
            :status="status.password_set ? 'Ingesteld. Laat leeg om het te behouden.' : 'Nog niet ingesteld.'"
            :error="saving.fieldError('password')"
          >
            <UiInput
              :id="id"
              v-model="form.password"
              :described-by="describedBy"
              type="password"
              placeholder="leeg = ongewijzigd"
              autocomplete="new-password"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Klantnummer"
            :error="saving.fieldError('customer_id')"
          >
            <UiInput
              :id="id"
              v-model="form.customer_id"
              :described-by="describedBy"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Station (3 letters)"
            hint="Het GO!-station dat je zendingen ophaalt."
            :error="saving.fieldError('responsible_station')"
          >
            <UiInput
              :id="id"
              v-model="form.responsible_station"
              :described-by="describedBy"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Transporteur"
            hint="De leverancier die in AquaTech GO! Express is."
            :error="saving.fieldError('supplier_id')"
          >
            <UiSelect
              :id="id"
              v-model="supplierId"
              :options="supplierOptions"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Standaard service"
          >
            <UiSelect
              :id="id"
              v-model="form.default_service"
              :options="serviceOptions"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Ophalen vanaf"
            :error="saving.fieldError('pickup_from')"
          >
            <UiInput
              :id="id"
              v-model="form.pickup_from"
              :described-by="describedBy"
              type="time"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Ophalen tot"
            :error="saving.fieldError('pickup_to')"
          >
            <UiInput
              :id="id"
              v-model="form.pickup_to"
              :described-by="describedBy"
              type="time"
            />
          </UiField>

          <h3 class="full sub-title">
            Ons adres (ophaaladres bij verkoop, afleveradres bij inkoop)
          </h3>
          <UiField
            v-slot="{ id, describedBy }"
            label="Naam"
            :error="saving.fieldError('address.name')"
          >
            <UiInput
              :id="id"
              v-model="form.address.name"
              :described-by="describedBy"
              autocomplete="organization"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Straat"
            :error="saving.fieldError('address.street')"
          >
            <UiInput
              :id="id"
              v-model="form.address.street"
              :described-by="describedBy"
              autocomplete="address-line1"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Huisnummer"
            :error="saving.fieldError('address.house_number')"
          >
            <UiInput
              :id="id"
              v-model="form.address.house_number"
              :described-by="describedBy"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Postcode"
            :error="saving.fieldError('address.postcode')"
          >
            <UiInput
              :id="id"
              v-model="form.address.postcode"
              :described-by="describedBy"
              autocomplete="postal-code"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Plaats"
            :error="saving.fieldError('address.city')"
          >
            <UiInput
              :id="id"
              v-model="form.address.city"
              :described-by="describedBy"
              autocomplete="address-level2"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Land (2 letters)"
            :error="saving.fieldError('address.country')"
          >
            <UiInput
              :id="id"
              v-model="form.address.country"
              :described-by="describedBy"
              autocomplete="country"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Telefoon"
            :error="saving.fieldError('address.phone')"
          >
            <UiInput
              :id="id"
              v-model="form.address.phone"
              :described-by="describedBy"
              type="tel"
              autocomplete="tel"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="E-mailadres"
            :error="saving.fieldError('address.email')"
          >
            <UiInput
              :id="id"
              v-model="form.address.email"
              :described-by="describedBy"
              type="email"
              autocomplete="email"
            />
          </UiField>
        </UiFormGrid>
      </UiCard>

      <UiCard title="Grenzen per service">
        <p class="muted">
          Per collo: gordelmaat (lengte + 2 × breedte + 2 × hoogte), maximale lengte en gewicht. Voor pallets geldt alleen
          het gewicht. Leeg = niet controleren. Vraag de grenzen van je contract na bij GO!.
        </p>
        <div
          v-for="(service, index) in form.services"
          :key="service.key"
          class="service"
        >
          <h3 class="sub-title">
            {{ service.label }}
          </h3>
          <UiFormGrid :columns="3">
            <UiField
              v-slot="{ id, describedBy }"
              label="Servicecode bij GO!"
              :error="saving.fieldError(`services.${index}.code`)"
            >
              <UiInput
                :id="id"
                v-model="service.code"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Max. gordelmaat (cm)"
              :error="saving.fieldError(`services.${index}.max_girth_mm`)"
            >
              <UiInput
                :id="id"
                v-model="service.girthCm"
                :described-by="describedBy"
                inputmode="decimal"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Max. lengte (cm)"
              :error="saving.fieldError(`services.${index}.max_length_mm`)"
            >
              <UiInput
                :id="id"
                v-model="service.lengthCm"
                :described-by="describedBy"
                inputmode="decimal"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Max. gewicht per collo (kg)"
              :error="saving.fieldError(`services.${index}.max_weight_grams`)"
            >
              <UiInput
                :id="id"
                v-model="service.weightKg"
                :described-by="describedBy"
                inputmode="decimal"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Max. gewicht per pallet (kg)"
              :error="saving.fieldError(`services.${index}.max_pallet_weight_grams`)"
            >
              <UiInput
                :id="id"
                v-model="service.palletKg"
                :described-by="describedBy"
                inputmode="decimal"
              />
            </UiField>
          </UiFormGrid>
        </div>
        <div class="actions">
          <UiButton
            type="submit"
            variant="primary"
            :busy="saving.busy.value"
          >
            Opslaan
          </UiButton>
          <UiButton
            :busy="testing.busy.value"
            @click="check"
          >
            Verbinding testen
          </UiButton>
        </div>
      </UiCard>
    </form>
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

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 16px;
}

.state {
  margin-block: 12px;
  color: var(--color-text-muted);
}

.state--ok {
  color: var(--color-success-text, var(--color-text));
}

.sub-title {
  margin: 8px 0 0;
  font-size: 1rem;
}

.service + .service {
  margin-top: 16px;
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
