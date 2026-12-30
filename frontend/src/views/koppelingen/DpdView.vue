<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { dpdPreload, saveDpd, testDpd, type DpdConnection, type DpdInput } from '@/api/dpd'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Beheer > Koppelingen > DPD verzendlabels (ADR 0056): Delis ID, password, depot and sender for the labels in the
 * orderpick app. The password is never shown; leave it empty to keep the stored one. Test mode uses the test
 * environment of DPD (those labels are not valid).
 */

const form = ref<DpdInput | null>(null)
const status = ref<DpdConnection | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()
const testing = useSubmit()

function fill(connection: DpdConnection): void {
  status.value = connection
  form.value = {
    enabled: connection.enabled,
    test: connection.test,
    delis_id: connection.delis_id,
    depot: connection.depot,
    sender: { ...connection.sender },
    password: '',
  }
}

onMounted(async () => {
  try {
    fill(await dpdPreload.take())
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})

const stateText = computed(() => {
  const connection = status.value
  if (connection === null) return ''
  if (connection.ready) {
    return connection.test
      ? 'Actief in testmodus: er komen labels uit de testomgeving van DPD. Zet de testmodus uit voor echte pakketten.'
      : 'Actief: de orderpick-app maakt echte DPD-labels.'
  }
  if (connection.enabled) return `Aan, maar nog niet klaar. Vul nog in: ${connection.missing.join(', ')}.`
  return 'Uit: de orderpick-app kan geen DPD-labels maken.'
})

function setSwitch(key: 'enabled' | 'test', event: Event): void {
  if (form.value !== null) form.value = { ...form.value, [key]: (event.target as HTMLInputElement).checked }
}

async function submit(): Promise<void> {
  const current = form.value
  if (current === null) return
  notice.value = null
  const ok = await saving.run(async () => {
    fill(await saveDpd(current))
  })
  if (ok) notice.value = 'De DPD-koppeling is opgeslagen.'
}

async function check(): Promise<void> {
  notice.value = null
  await testing.run(async () => {
    const answer = await testDpd()
    notice.value = `Inloggen bij DPD lukt (depot ${answer.depot || 'onbekend'}${answer.test ? ', testomgeving' : ''}).`
  })
}
</script>

<template>
  <UiPageHeader
    title="DPD verzendlabels"
  />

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
      <UiCard title="Koppeling met DPD">
        <p class="muted">
          Met deze koppeling maakt de orderpick-app het verzendlabel voor DPD-zendingen. De picker tikt op de knop voor het
          label, krijgt het label om af te drukken en de volgcode komt bij de bestelling en in de verzendmail. De
          inloggegevens en het depotnummer vind je in de DPD-plug-in van de oude webshop, of vraag ze aan bij DPD.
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
            <span class="toggle-label">Verzendlabels via DPD aanzetten</span>
          </label>
          <label class="toggle full">
            <input
              type="checkbox"
              name="test"
              :checked="form.test"
              @change="setSwitch('test', $event)"
            >
            <span class="toggle-label">Testmodus: labels uit de testomgeving van DPD zijn niet geldig voor echte pakketten</span>
          </label>
          <UiField
            v-slot="{ id, describedBy }"
            label="Delis ID"
            :error="saving.fieldError('delis_id')"
          >
            <UiInput
              :id="id"
              v-model="form.delis_id"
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
            label="Depotnummer (4 cijfers)"
            :error="saving.fieldError('depot')"
          >
            <UiInput
              :id="id"
              v-model="form.depot"
              :described-by="describedBy"
              inputmode="numeric"
              placeholder="0522"
              autocomplete="off"
            />
          </UiField>
          <h3 class="full sender-title">
            Afzender op het label
          </h3>
          <UiField
            v-slot="{ id, describedBy }"
            class="span-2"
            label="Naam"
            :error="saving.fieldError('sender.name')"
          >
            <UiInput
              :id="id"
              v-model="form.sender.name"
              :described-by="describedBy"
              autocomplete="organization"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            class="span-2"
            label="Straat en huisnummer"
            :error="saving.fieldError('sender.street')"
          >
            <UiInput
              :id="id"
              v-model="form.sender.street"
              :described-by="describedBy"
              placeholder="Industrieweg 12"
              autocomplete="street-address"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Postcode"
            :error="saving.fieldError('sender.postcode')"
          >
            <UiInput
              :id="id"
              v-model="form.sender.postcode"
              :described-by="describedBy"
              autocomplete="postal-code"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Plaats"
            :error="saving.fieldError('sender.city')"
          >
            <UiInput
              :id="id"
              v-model="form.sender.city"
              :described-by="describedBy"
              autocomplete="address-level2"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Telefoon"
            :error="saving.fieldError('sender.phone')"
          >
            <UiInput
              :id="id"
              v-model="form.sender.phone"
              :described-by="describedBy"
              type="tel"
              autocomplete="tel"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="E-mailadres"
            :error="saving.fieldError('sender.email')"
          >
            <UiInput
              :id="id"
              v-model="form.sender.email"
              :described-by="describedBy"
              type="email"
              autocomplete="email"
            />
          </UiField>
        </UiFormGrid>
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

.sender-title {
  margin: 8px 0 0;
  font-size: 1rem;
}

@media (min-width: 1000px) {
  .span-2 {
    grid-column: span 2;
  }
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
