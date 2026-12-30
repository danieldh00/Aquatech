<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  disconnectVisma,
  fetchVismaLog,
  fetchVismaOptions,
  moment,
  saveVismaApp,
  saveVismaControls,
  saveVismaSettings,
  startVismaConnect,
  syncVisma,
  vismaPreload,
  type Visma,
  type VismaLogLine,
  type VismaOptions,
  type VismaParts,
} from '@/api/visma'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import SalesTabs from '../sales/SalesTabs.vue'
import { INVOICE_SUBTITLE, INVOICE_TABS, INVOICE_TITLE } from '../facturen/invoice-tabs'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'

import './visma.css'

/**
 * Beheer > Visma (ADR 0051): the own app registration at Visma, connecting, the Visma article per revenue category,
 * automatic sending, pause and parts, what the connection does, and its log. As Facturen > Visma in the old app.
 */

const props = withDefaults(defineProps<{
  /** 'status' = Facturen > Visma (status, send now, log); 'settings' = Beheer > Koppelingen > Visma (connection and choices). */
  view?: 'status' | 'settings'
}>(), { view: 'settings' })
const statusPart = computed(() => props.view === 'status')

const route = useRoute()
const state = ref<Visma | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const submit = useSubmit()
const options = ref<VismaOptions | null>(null)

const app = reactive({ client_id: '', environment: 'sandbox', redirect_uri: '', client_secret: '', clear_secret: false })
const choices = reactive<{ articles: Record<string, string>; terms: string; auto_sync: boolean; since: string }>({ articles: {}, terms: '', auto_sync: false, since: '' })

const log = ref<VismaLogLine[]>([])
const logNext = ref<string | null>(null)
const onlyErrors = ref(false)

const ENVIRONMENTS = [{ value: 'sandbox', label: 'Sandbox (test)' }, { value: 'production', label: 'Productie' }] as const
const LOG_COLUMNS = [
  { key: 'at', label: 'Moment', width: 'medium' },
  { key: 'kind', label: 'Soort', width: 'small' },
  { key: 'message', label: 'Melding' },
  { key: 'actor', label: 'Door', width: 'medium' },
] as const

const connected = computed(() => state.value?.connected === true)

/** The choice list of a revenue category: the articles from Visma, or the stored id while they are not fetched. */
function articleOptions(key: string): { value: string; label: string }[] {
  const list = (options.value?.articles ?? []).map((article) => ({ value: article.id, label: `${article.number} ${article.name}`.trim() }))
  const current = choices.articles[key] ?? ''
  if (current !== '' && !list.some((item) => item.value === current)) list.unshift({ value: current, label: 'Gekozen artikel (haal de lijst op om de naam te zien)' })
  return [{ value: '', label: 'Nog niet gekozen' }, ...list]
}

const termOptions = computed(() => {
  const list = (options.value?.terms ?? []).map((term) => ({ value: term.id, label: `${term.name} (${String(term.days)} dagen)` }))
  if (choices.terms !== '' && !list.some((item) => item.value === choices.terms)) list.unshift({ value: choices.terms, label: 'Gekozen termijn (haal de lijst op om de naam te zien)' })
  return [{ value: '', label: 'Nog niet gekozen' }, ...list]
})

type Block = 'app' | 'choices'

/** Shows the new state and fills only these forms, so what is typed in another block stays. */
function fill(source: Visma, blocks: Block[] = []): void {
  state.value = source
  if (blocks.includes('app')) fillApp(source)
  if (blocks.includes('choices')) fillChoices(source)
}

function fillApp(source: Visma): void {
  app.client_id = source.app.client_id
  app.environment = source.app.environment
  app.redirect_uri = source.app.redirect_uri
  app.client_secret = ''
  app.clear_secret = false
}

function fillChoices(source: Visma): void {
  choices.articles = { ...source.settings.articles }
  choices.terms = source.settings.terms_of_payment_id
  choices.auto_sync = source.settings.auto_sync
  choices.since = source.settings.since
}

async function loadLog(more = false): Promise<void> {
  const page = await fetchVismaLog(more ? logNext.value : null, onlyErrors.value)
  log.value = more ? [...log.value, ...page.items] : page.items
  logNext.value = page.next
}

onMounted(async () => {
  const outcome = route.query.visma
  if (outcome === 'verbonden') notice.value = 'Verbonden met Visma.'
  try {
    const [loaded] = await Promise.all([vismaPreload.take(), loadLog()])
    fill(loaded, ['app', 'choices'])
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

async function act(action: () => Promise<Visma>, message: string, blocks: Block[] = []): Promise<boolean> {
  notice.value = null
  const ok = await submit.run(async () => {
    fill(await action(), blocks)
    await loadLog()
  })
  if (ok) notice.value = message
  return ok
}

function saveApp(): Promise<boolean> {
  return act(() => saveVismaApp({
    client_id: app.client_id.trim(),
    environment: app.environment,
    redirect_uri: app.redirect_uri.trim() === '' ? null : app.redirect_uri.trim(),
    client_secret: app.client_secret.trim() === '' ? null : app.client_secret.trim(),
    clear_secret: app.clear_secret,
  }), 'App-gegevens opgeslagen.', ['app'])
}

async function connect(): Promise<void> {
  notice.value = null
  await submit.run(async () => {
    const { url } = await startVismaConnect()
    window.location.assign(url)
  })
}

function disconnect(): Promise<boolean> {
  return act(async () => {
    const result = await disconnectVisma()
    return result
  }, 'Verbinding verbroken.')
}

async function fetchOptions(): Promise<void> {
  notice.value = null
  await submit.run(async () => {
    options.value = await fetchVismaOptions()
    await loadLog()
  })
}

function saveChoices(): Promise<boolean> {
  return act(() => saveVismaSettings({
    articles: Object.fromEntries(Object.entries(choices.articles).filter(([, id]) => id !== '')),
    terms_of_payment_id: choices.terms === '' ? null : choices.terms,
    auto_sync: choices.auto_sync,
    since: choices.since === '' ? null : choices.since,
  }), 'Keuzes opgeslagen.', ['choices'])
}

function togglePause(paused: boolean): Promise<boolean> {
  return act(() => saveVismaControls({ paused }), paused ? 'Koppeling gepauzeerd.' : 'Koppeling hervat.')
}

function togglePart(key: keyof VismaParts, on: boolean): Promise<boolean> {
  return act(() => saveVismaControls({ parts: { [key]: on } }), 'Opgeslagen.')
}

async function sendNow(): Promise<void> {
  notice.value = null
  const holder: { message: string } = { message: '' }
  const ok = await submit.run(async () => {
    const result = await syncVisma()
    fill(result.status)
    await loadLog()
    holder.message = `${String(result.sent)} verstuurd, ${String(result.failed)} mislukt.${result.errors.length > 0 ? ` ${result.errors.join(' ')}` : ''}`
  })
  if (ok) notice.value = holder.message
}

/** Saves a tick at once; when that fails the box goes back to what is stored. */
async function onTick(event: Event, change: (on: boolean) => Promise<boolean>): Promise<void> {
  const box = event.target as HTMLInputElement
  const wanted = box.checked
  if (!(await change(wanted))) box.checked = !wanted
}

function onPartChange(key: keyof VismaParts, event: Event): void {
  void onTick(event, (on) => togglePart(key, on))
}

function onPauseChange(event: Event): void {
  void onTick(event, togglePause)
}

function onErrorsChange(): void {
  void loadLog()
}
</script>

<template>
  <template v-if="statusPart">
    <UiPageHeader
      :title="INVOICE_TITLE"
      :subtitle="INVOICE_SUBTITLE"
    />

    <SalesTabs
      label="Facturen"
      current="visma"
      :items="INVOICE_TABS"
    />
  </template>
  <UiPageHeader
    v-else
    title="Visma eAccounting"
    subtitle="Verbinden, app-gegevens en keuzes van de koppeling met de boekhouding."
  />

  <div class="vm-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De koppeling kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="submit.error.value"
      tone="error"
    >
      {{ submit.error.value }}
    </UiAlert>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>

    <template v-if="state">
      <UiCard title="Verbinding">
        <template #actions>
          <UiButton
            v-if="connected && statusPart"
            :busy="submit.busy.value"
            :disabled="state.settings.paused"
            @click="sendNow"
          >
            Nu doorsturen
          </UiButton>
          <UiButton
            v-if="connected && !statusPart"
            variant="danger"
            :busy="submit.busy.value"
            @click="disconnect"
          >
            Verbinding verbreken
          </UiButton>
          <UiButton
            v-else-if="!statusPart"
            variant="primary"
            :busy="submit.busy.value"
            :disabled="!state.configured"
            @click="connect"
          >
            Verbinden met Visma
          </UiButton>
        </template>
        <p
          v-if="connected"
          class="vm-line"
        >
          <UiPill tone="success">
            Verbonden
          </UiPill>
          {{ state.settings.company_name || 'Visma-administratie' }}
          <span class="vm-muted">({{ state.settings.environment === 'production' ? 'productie' : 'sandbox' }}, sinds {{ moment(state.settings.connected_at) }}{{ state.settings.connected_by ? ` door ${state.settings.connected_by}` : '' }})</span>
        </p>
        <p
          v-else
          class="vm-line"
        >
          <UiPill>Niet verbonden</UiPill>
          <span class="vm-muted">
            <template v-if="statusPart">De koppeling is nog niet verbonden: verbind bij <RouterLink :to="{ name: 'visma-settings' }">Beheer &gt; Koppelingen &gt; Visma</RouterLink>.</template>
            <template v-else>{{ state.configured ? 'Klik op Verbinden en meld je aan bij Visma.' : 'Vul eerst de app-gegevens hieronder in.' }}</template>
          </span>
        </p>
        <p
          v-if="connected && statusPart"
          class="vm-line vm-muted"
        >
          {{ state.settings.paused ? 'De koppeling is gepauzeerd.' : state.settings.auto_sync ? 'Automatisch doorsturen staat aan' : 'Automatisch doorsturen staat uit; gebruik Nu doorsturen of de knop op een factuur' }}{{ state.settings.since ? `, facturen vanaf ${state.settings.since}` : '' }}.
          <RouterLink :to="{ name: 'visma-settings' }">
            Instellingen
          </RouterLink>
        </p>
        <p class="vm-line">
          Wachtend: <strong>{{ state.pending }}</strong>
          <template v-if="state.failed > 0">
            · <UiPill tone="danger">{{ state.failed }} met fout</UiPill>
          </template>
          <template v-if="state.held > 0">
            · {{ state.held }} wachten omdat een onderdeel uit staat
          </template>
        </p>
      </UiCard>

      <UiCard
        v-if="!statusPart"
        title="Bediening"
      >
        <label class="vm-check">
          <input
            type="checkbox"
            :checked="state.settings.paused"
            :disabled="submit.busy.value"
            @change="onPauseChange"
          >
          Koppeling pauzeren: er gaat niets naar Visma
        </label>
        <label
          v-for="part in state.parts"
          :key="part.key"
          class="vm-check"
        >
          <input
            type="checkbox"
            :checked="state.settings.parts[part.key]"
            :disabled="submit.busy.value"
            @change="onPartChange(part.key, $event)"
          >
          {{ part.label }}
        </label>
      </UiCard>

      <UiCard
        v-if="!statusPart"
        title="Keuzes"
      >
        <template #actions>
          <UiButton
            :busy="submit.busy.value"
            :disabled="!connected"
            @click="fetchOptions"
          >
            Artikelen ophalen uit Visma
          </UiButton>
          <UiButton
            variant="primary"
            :busy="submit.busy.value"
            @click="saveChoices"
          >
            Opslaan
          </UiButton>
        </template>
        <p class="vm-muted">
          Elke factuurregel gaat op het Visma-artikel van zijn omzetcategorie; dat artikel bepaalt in Visma grootboek en btw.
        </p>
        <UiFormGrid :columns="2">
          <UiField
            v-for="category in state.categories"
            :key="category.key"
            v-slot="{ id, describedBy, invalid }"
            :label="`${category.name} (${category.group}, ${String(category.rate)}%)`"
            :error="submit.fieldError(`articles.${category.key}`)"
          >
            <UiSelect
              :id="id"
              v-model="choices.articles[category.key]"
              :options="articleOptions(category.key)"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Betalingstermijn voor nieuwe klanten"
            :error="submit.fieldError('terms_of_payment_id')"
          >
            <UiSelect
              :id="id"
              v-model="choices.terms"
              :options="termOptions"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Facturen vanaf"
            hint="Oudere facturen staan al in Visma. Leeg bij automatisch = vanaf vandaag."
            :error="submit.fieldError('since')"
          >
            <UiInput
              :id="id"
              v-model="choices.since"
              type="date"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
        </UiFormGrid>
        <label class="vm-check">
          <input
            v-model="choices.auto_sync"
            type="checkbox"
          >
          Automatisch doorsturen kort na definitief (en elke 10 minuten)
        </label>
      </UiCard>

      <UiCard
        v-if="!statusPart"
        title="App-gegevens bij Visma"
      >
        <template #actions>
          <UiButton
            variant="primary"
            :busy="submit.busy.value"
            @click="saveApp"
          >
            Opslaan
          </UiButton>
        </template>
        <p class="vm-muted">
          De eigen app-registratie van deze organisatie bij Visma. Wijzigen kan pas na Verbinding verbreken.
        </p>
        <UiFormGrid :columns="2">
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Client ID"
            :error="submit.fieldError('client_id')"
          >
            <UiInput
              :id="id"
              v-model="app.client_id"
              autocomplete="off"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Omgeving"
            :error="submit.fieldError('environment')"
          >
            <UiSelect
              :id="id"
              v-model="app.environment"
              :options="ENVIRONMENTS"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Client secret"
            :status="state.app.secret_set ? 'Ingevuld. Laat leeg om hem te houden.' : 'Nog niet ingevuld.'"
            :error="submit.fieldError('client_secret')"
          >
            <UiInput
              :id="id"
              v-model="app.client_secret"
              type="password"
              autocomplete="new-password"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            class="vm-wrap"
            label="Redirect URI"
            :status="state.app.default_redirect ? `Leeg = ${state.app.default_redirect}` : 'Leeg = het openbare adres van de app (Beheer > Instellingen) + /app/beheer/koppelingen/visma/terug.'"
            :error="submit.fieldError('redirect_uri')"
          >
            <UiInput
              :id="id"
              v-model="app.redirect_uri"
              type="url"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
        </UiFormGrid>
        <label
          v-if="state.app.secret_set"
          class="vm-check"
        >
          <input
            v-model="app.clear_secret"
            type="checkbox"
          >
          Client secret wissen
        </label>
      </UiCard>

      <UiCard
        v-if="!statusPart"
        title="Wat de koppeling doet"
      >
        <ul class="vm-list">
          <li
            v-for="part in state.overview.parts"
            :key="part.key"
          >
            <strong>{{ part.title }}</strong> ({{ part.direction === 'naar' ? 'naar Visma' : 'uit Visma' }}): {{ part.text }}
          </li>
        </ul>
        <p class="vm-muted">
          {{ state.overview.not_done }}
        </p>
        <h3 class="vm-subtitle">
          Toestemmingen bij Visma
        </h3>
        <ul class="vm-list">
          <li
            v-for="scope in state.overview.scopes"
            :key="scope.key"
          >
            <strong>{{ scope.title }}</strong>: {{ scope.text }}
          </li>
        </ul>
      </UiCard>

      <UiCard
        v-if="statusPart"
        title="Logboek"
      >
        <template #actions>
          <label class="vm-check vm-check--inline">
            <input
              v-model="onlyErrors"
              type="checkbox"
              @change="onErrorsChange"
            >
            Alleen fouten
          </label>
        </template>
        <UiTable
          :columns="LOG_COLUMNS"
          :rows="log"
          :row-key="(line) => line.id"
          caption="Logboek van de Visma-koppeling"
          empty="Nog niets gebeurd."
        >
          <template #cell-at="{ row }">
            {{ moment(row.at) }}
          </template>
          <template #cell-kind="{ row }">
            <UiPill :tone="row.ok ? 'neutral' : 'danger'">
              {{ row.kind }}
            </UiPill>
          </template>
          <template #cell-message="{ row }">
            {{ row.reference ? `${row.reference}: ` : '' }}{{ row.message }}<template v-if="row.count > 1">
              ({{ row.count }}×, laatst {{ moment(row.last_at) }})
            </template>
          </template>
          <template #cell-actor="{ row }">
            {{ row.source === 'handmatig' ? row.actor || 'handmatig' : 'automatisch' }}
          </template>
        </UiTable>
        <p
          v-if="logNext"
          class="vm-more"
        >
          <UiButton @click="loadLog(true)">
            Meer laden
          </UiButton>
        </p>
      </UiCard>
    </template>
  </div>
</template>
