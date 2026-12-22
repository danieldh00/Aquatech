<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchRoles, rolesPreload, type RightsCatalogue, type Role } from '@/api/team'
import RoleEditor from '@/components/team/RoleEditor.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'

/**
 * Beheer > Rollen: the roles, and one role in the editor (ADR 0020 and 0168). The fixed role Beheerder cannot change.
 */

const roles = ref<Role[]>([])
const catalogue = ref<RightsCatalogue>({ data: [], kinds: {}, groups: {}, levels: {}, domains: [], templates: [] })
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
/** The role in the editor; `role: null` is a new one. */
const editing = ref<{ role: Role | null } | null>(null)

const columns = [
  { key: 'name', label: 'Naam' },
  { key: 'description', label: 'Omschrijving' },
  { key: 'kind', label: 'Soort' },
  { key: 'users_count', label: 'Gebruikers', align: 'right' as const },
  { key: 'actions', label: 'Acties', align: 'right' as const },
]

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

onMounted(async () => {
  try {
    const [allRoles, rights] = await rolesPreload.take()
    roles.value = allRoles
    catalogue.value = rights
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    loading.value = false
  }
})

function kindLabel(kind: string): string {
  return catalogue.value.kinds[kind] ?? kind
}

function edit(role: Role | null): void {
  notice.value = null
  editing.value = { role }
  window.scrollTo({ top: 0 })
}

async function saved(message: string): Promise<void> {
  editing.value = null
  notice.value = message
  try {
    roles.value = await fetchRoles()
  } catch (error) {
    loadError.value = errorText(error)
  }
}
</script>

<template>
  <RoleEditor
    v-if="editing"
    :role="editing.role"
    :catalogue="catalogue"
    @close="editing = null"
    @saved="saved"
  />
  <template v-else>
    <UiPageHeader
      title="Rollen"
      subtitle="Wat elke rol mag. Een wijziging geldt bij het volgende verzoek van de gebruikers met die rol."
    >
      <template #actions>
        <UiButton
          variant="primary"
          :disabled="loading || loadError !== null"
          @click="edit(null)"
        >
          Nieuwe rol
        </UiButton>
      </template>
    </UiPageHeader>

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
        De rollen konden niet worden geladen: {{ loadError }}
      </UiAlert>

      <UiCard>
        <UiTable
          :columns="columns"
          :rows="roles"
          :row-key="(role) => role.id"
          caption="Rollen"
          :empty="loading ? 'Rollen laden…' : 'Geen rollen.'"
        >
          <template #cell-name="{ row }">
            <span class="role-name">{{ row.name }}</span>
            <UiPill
              v-if="row.locked"
              tone="info"
            >
              Vast
            </UiPill>
            <UiPill v-else-if="row.is_default">
              Standaard
            </UiPill>
          </template>
          <template #cell-description="{ row }">
            {{ row.description ?? '–' }}
          </template>
          <template #cell-kind="{ row }">
            {{ kindLabel(row.kind) }}
          </template>
          <template #cell-actions="{ row }">
            <span
              v-if="row.locked"
              class="muted"
            >Niet te wijzigen</span>
            <UiButton
              v-else
              variant="ghost"
              :aria-label="`Rol ${row.name} bewerken`"
              @click="edit(row)"
            >
              Bewerken
            </UiButton>
          </template>
        </UiTable>
        <p class="hint note">
          De beheerder heeft vaste rechten, zodat er altijd iemand kan beheren. Een klantrol kan alleen klantrechten krijgen.
        </p>
      </UiCard>
    </div>
  </template>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.role-name {
  margin-right: 8px;
}

.muted {
  color: var(--color-text-muted);
}

.note {
  margin-top: 12px;
}
</style>
