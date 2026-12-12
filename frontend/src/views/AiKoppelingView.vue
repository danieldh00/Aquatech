<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'

import { connectionsPreload, fetchConnections, fetchTools, revokeConnection, type Connection, type ConnectorTool } from '@/api/ai-connector'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'

/**
 * AI-koppeling: the AI apps (Claude, ChatGPT) connected to the user's account, and the address to connect one.
 * Revoking ends a connection at once. With the right `beheer` the screen can also show and revoke everyone's.
 */

const connections = ref<Connection[]>([])
const available = ref(false)
const url = ref('')
const canManageAll = ref(false)
const scope = ref('own')
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const revokeError = ref<string | null>(null)
const confirming = ref<string | null>(null)
const busy = ref(false)
const tools = ref<ConnectorTool[]>([])
const toolsError = ref<string | null>(null)
let toolsLoaded = false

const toolColumns = [
  { key: 'title', label: 'Tool', width: 'large' as const },
  { key: 'kind', label: 'Soort' },
  { key: 'rights', label: 'Vereist recht' },
  { key: 'available', label: 'Beschikbaar' },
]

const scopeOptions = [
  { value: 'own', label: 'Mijn koppelingen' },
  { value: 'all', label: 'Alle koppelingen' },
]

const showAll = computed(() => scope.value === 'all' && canManageAll.value)
const columns = computed(() => [
  { key: 'app', label: 'App' },
  ...(showAll.value ? [{ key: 'user', label: 'Gebruiker' }] : []),
  { key: 'scopes', label: 'Mag', width: 'large' as const },
  { key: 'last_used_at', label: 'Laatst gebruikt' },
  { key: 'valid_until', label: 'Geldig tot' },
  { key: 'actions', label: 'Actie', align: 'right' as const },
])

const dateFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })

function formatDate(iso: string | null): string {
  if (iso === null) return 'Nog niet'
  const date = new Date(iso)
  return Number.isNaN(date.getTime()) ? iso : dateFormat.format(date)
}

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

async function load(take = false): Promise<void> {
  try {
    const page = take ? await connectionsPreload.take() : await fetchConnections(showAll.value)
    connections.value = page.data
    available.value = page.available
    url.value = page.url
    canManageAll.value = page.can_manage_all
    loadError.value = null
    if (page.can_manage_all && !toolsLoaded) {
      toolsLoaded = true
      void loadTools()
    }
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    loading.value = false
  }
}

/** The overview of tools is extra: a failure shows its own message and leaves the connections alone. */
async function loadTools(): Promise<void> {
  try {
    tools.value = await fetchTools()
    toolsError.value = null
  } catch (error) {
    toolsError.value = errorText(error)
  }
}

onMounted(() => load(true))
watch(scope, () => load())

async function revoke(connection: Connection): Promise<void> {
  if (confirming.value !== connection.id) {
    confirming.value = connection.id
    return
  }
  busy.value = true
  revokeError.value = null
  try {
    await revokeConnection(connection.id)
    notice.value = `De koppeling met ${connection.app} is ingetrokken.`
    confirming.value = null
    await load()
  } catch (error) {
    revokeError.value = errorText(error)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <UiPageHeader
    title="AI-koppeling"
    subtitle="AI-apps die namens jou in AquaTech mogen werken. Intrekken stopt een koppeling direct."
  />

  <div class="stack">
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De koppelingen konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiCard
      v-if="!loading"
      title="Een app koppelen"
    >
      <template v-if="available">
        <p class="text">
          Voeg in Claude of ChatGPT een koppeling (connector) toe met dit adres. De app vraagt daarna hier om toestemming.
        </p>
        <p class="address">
          <code>{{ url }}</code>
        </p>
      </template>
      <p
        v-else
        class="text"
      >
        Koppelen kan nu niet: de AI-koppeling staat uit, of je rol mag er niets mee. Bestaande koppelingen kun je wel intrekken.
      </p>
    </UiCard>

    <UiCard title="Gekoppelde apps">
      <UiFormGrid
        v-if="canManageAll"
        :columns="3"
      >
        <UiField
          v-slot="{ id, describedBy }"
          label="Toon"
        >
          <UiSelect
            :id="id"
            v-model="scope"
            :described-by="describedBy"
            :options="scopeOptions"
          />
        </UiField>
      </UiFormGrid>
      <UiAlert
        v-if="revokeError"
        tone="error"
      >
        {{ revokeError }}
      </UiAlert>
      <UiEmpty v-if="loading">
        Koppelingen laden…
      </UiEmpty>
      <UiTable
        v-else
        :columns="columns"
        :rows="connections"
        :row-key="(connection) => connection.id"
        caption="Gekoppelde apps"
        empty="Er zijn geen gekoppelde apps."
      >
        <template #cell-app="{ row }">
          {{ row.app }}<span class="host">{{ row.host }}</span>
        </template>
        <template #cell-user="{ row }">
          {{ row.user?.name ?? '' }}
        </template>
        <template #cell-scopes="{ row }">
          <ul class="scopes">
            <li
              v-for="item in row.scopes"
              :key="item.key"
            >
              {{ item.label }}
            </li>
          </ul>
        </template>
        <template #cell-last_used_at="{ row }">
          {{ formatDate(row.last_used_at) }}
        </template>
        <template #cell-valid_until="{ row }">
          {{ formatDate(row.valid_until) }}
        </template>
        <template #cell-actions="{ row }">
          <UiButton
            :variant="confirming === row.id ? 'danger' : 'secondary'"
            :busy="busy && confirming === row.id"
            :aria-label="confirming === row.id ? `Ja, koppeling met ${row.app} intrekken` : `Koppeling met ${row.app} intrekken`"
            @click="revoke(row)"
          >
            {{ confirming === row.id ? 'Ja, intrekken' : 'Intrekken' }}
          </UiButton>
        </template>
      </UiTable>
    </UiCard>

    <UiCard
      v-if="canManageAll"
      title="Wat een AI-app kan"
    >
      <UiAlert
        v-if="toolsError"
        tone="error"
      >
        Het overzicht kon niet worden geladen: {{ toolsError }}
      </UiAlert>
      <UiTable
        v-else
        :columns="toolColumns"
        :rows="tools"
        :row-key="(tool) => tool.name"
        caption="Tools van de AI-koppeling"
        empty="Geen tools."
      >
        <template #cell-title="{ row }">
          {{ row.title }}<span class="host">{{ row.summary }}</span>
        </template>
        <template #cell-rights="{ row }">
          {{ row.rights.length === 0 ? 'Geen' : row.rights.join(', ') }}
        </template>
        <template #cell-available="{ row }">
          {{ row.available ? 'Ja' : 'Nee' }}
        </template>
      </UiTable>
    </UiCard>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.text {
  margin: 0 0 8px;
}

.address {
  margin: 0;
  overflow-wrap: anywhere;
}

.host {
  display: block;
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}

.scopes {
  margin: 0;
  padding-left: 18px;
}
</style>
