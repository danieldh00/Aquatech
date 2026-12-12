<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { dpdPreload, saveDpd, testDpd, type DpdConnection, type DpdInput } from '@/api/dpd'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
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
    subtitle="Koppeling met DPD Nederland voor de labels in de orderpick-app."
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
      <UiCard title="Status">
        <p>
          <UiPill :tone="status.ready ? 'success' : 'warning'">
            {{ status.ready ? 'Klaar voor gebruik' : status.enabled ? 'Nog niet compleet' : 'Uit' }}
          </UiPill>
        </p>
        <p
          v-if="status.missing.length > 0"
          class="muted"
        >
          Nog in te vullen: {{ status.missing.join(', ') }}.
        </p>
        <UiFormGrid>
          <label class="toggle">
            <input
              type="checkbox"
              name="enabled"
              :checked="form.enabled"
              @change="setSwitch('enabled', $event)"
            >
            <span class="toggle-label">Labels maken via DPD</span>
          </label>
          <label class="toggle">
            <input
              type="checkbox"
              name="test"
              :checked="form.test"
              @change="setSwitch('test', $event)"
            >
            <span class="toggle-label">Testomgeving (labels zijn niet geldig)</span>
          </label>
        </UiFormGrid>
      </UiCard>

      <UiCard title="Inloggen bij DPD">
        <UiFormGrid :columns="3">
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
            :hint="status.password_set ? 'Ingesteld. Leeg laten om het te houden.' : 'Nog niet ingesteld.'"
            :error="saving.fieldError('password')"
          >
            <UiInput
              :id="id"
              v-model="form.password"
              :described-by="describedBy"
              type="password"
              autocomplete="new-password"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Depot"
            hint="Vier cijfers."
            :error="saving.fieldError('depot')"
          >
            <UiInput
              :id="id"
              v-model="form.depot"
              :described-by="describedBy"
              inputmode="numeric"
              autocomplete="off"
            />
          </UiField>
        </UiFormGrid>
      </UiCard>

      <UiCard title="Afzender op het label">
        <UiFormGrid :columns="3">
          <UiField
            v-slot="{ id, describedBy }"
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
            label="Straat en huisnummer"
            :error="saving.fieldError('sender.street')"
          >
            <UiInput
              :id="id"
              v-model="form.sender.street"
              :described-by="describedBy"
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
      </UiCard>

      <div class="actions">
        <UiButton
          :busy="testing.busy.value"
          @click="check"
        >
          Verbinding testen
        </UiButton>
        <UiButton
          type="submit"
          variant="primary"
          :busy="saving.busy.value"
        >
          Opslaan
        </UiButton>
      </div>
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
  justify-content: flex-end;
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
