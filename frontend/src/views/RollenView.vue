<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { createRole, deleteRole, fetchRoles, rolesPreload, updateRole, type Right, type RightsCatalogue, type Role } from '@/api/team'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'

import { neededBy, rightsWithNeeds } from '@/utils/rights'

/**
 * Beheer > Rollen: what each role may do (ADR 0020). The fixed role Beheerder cannot change; a default role cannot be
 * removed. Rights that another chosen right needs are switched on automatically, as the server does.
 */

const roles = ref<Role[]>([])
const catalogue = ref<RightsCatalogue>({ data: [], kinds: {} })
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)

const columns = [
  { key: 'name', label: 'Naam' },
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

async function reload(): Promise<void> {
  try {
    roles.value = await fetchRoles()
  } catch (error) {
    loadError.value = errorText(error)
  }
}

function kindLabel(kind: string): string {
  return catalogue.value.kinds[kind] ?? kind
}

const kindOptions = computed(() => Object.entries(catalogue.value.kinds).map(([value, label]) => ({ value, label })))

// The role dialog, for a new and an existing role.
const editing = ref<Role | null>(null)
const dialogOpen = ref(false)
const form = ref({ name: '', description: '', kind: 'medewerker' })
/** The rights the user ticked; the rights they need are added on top (`checked`). */
const chosen = ref<string[]>([])
const saving = useSubmit()
const confirmDelete = ref(false)

const isNew = computed(() => editing.value === null)
const checked = computed(() => rightsWithNeeds(chosen.value, catalogue.value.data))

/** Rights that fit the kind of role; a locked right only shows for a role that already has it. */
const visibleRights = computed<Right[]>(() =>
  catalogue.value.data.filter((right) => right.kinds.includes(form.value.kind) || (right.locked && checked.value.includes(right.key))),
)

/** Labels of the ticked rights that need this one ("nodig voor …"), empty when nothing needs it. */
function requiredBy(right: Right): string[] {
  return neededBy(right.key, checked.value, catalogue.value.data)
    .map((key) => catalogue.value.data.find((item) => item.key === key)?.label ?? key)
}

function isLockedFor(right: Right): boolean {
  return right.locked || requiredBy(right).length > 0
}

function toggle(right: Right, on: boolean): void {
  chosen.value = on ? [...chosen.value, right.key] : chosen.value.filter((key) => key !== right.key)
}

const generalError = computed(() => {
  const field = saving.fieldError('rights') ?? saving.fieldError('role') ?? saving.fieldError('kind')
  if (field !== undefined) return field
  const shownAtField = ['name', 'description'].some((name) => saving.fieldError(name) !== undefined)
  return shownAtField ? null : saving.error.value
})

function resetDialog(): void {
  saving.error.value = null
  saving.fieldErrors.value = {}
  confirmDelete.value = false
  dialogOpen.value = true
}

function openNew(): void {
  editing.value = null
  form.value = { name: '', description: '', kind: 'medewerker' }
  chosen.value = []
  resetDialog()
}

function openEdit(role: Role): void {
  editing.value = role
  form.value = { name: role.name, description: role.description ?? '', kind: role.kind }
  chosen.value = [...role.rights]
  resetDialog()
}

/** Changing the kind of a new role drops rights that do not fit it. */
function setKind(kind: string): void {
  form.value.kind = kind
  chosen.value = chosen.value.filter((key) => catalogue.value.data.find((right) => right.key === key)?.kinds.includes(kind) === true)
}

async function submit(): Promise<void> {
  const role = editing.value
  const description = form.value.description.trim() === '' ? null : form.value.description
  const rights = checked.value.filter((key) => catalogue.value.data.find((right) => right.key === key)?.locked !== true)
  const name = form.value.name
  const ok = await saving.run(async () => {
    if (role === null) {
      await createRole({ name, description, kind: form.value.kind, rights })
    } else {
      await updateRole(role.id, { name, description, rights })
    }
  })
  if (!ok) return
  dialogOpen.value = false
  notice.value = role === null ? `De rol ${name.trim()} is toegevoegd.` : `De rol ${name.trim()} is opgeslagen.`
  await reload()
}

async function remove(): Promise<void> {
  const role = editing.value
  if (role === null) return
  if (!confirmDelete.value) {
    confirmDelete.value = true
    return
  }
  const ok = await saving.run(() => deleteRole(role.id))
  confirmDelete.value = false
  if (!ok) return
  dialogOpen.value = false
  notice.value = `De rol ${role.name} is verwijderd.`
  await reload()
}
</script>

<template>
  <UiPageHeader
    title="Rollen"
    subtitle="Wat elke rol mag. Een wijziging geldt bij het volgende verzoek van de gebruikers met die rol."
  >
    <template #actions>
      <UiButton
        variant="primary"
        :disabled="loading || loadError !== null"
        @click="openNew"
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
            @click="openEdit(row)"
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

  <UiDialog
    v-model:open="dialogOpen"
    :title="isNew ? 'Nieuwe rol' : `Rol ${editing?.name ?? ''} bewerken`"
  >
    <form
      id="role-form"
      novalidate
      @submit.prevent="submit"
    >
      <UiFormGrid>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Naam"
          required
          :error="saving.fieldError('name')"
        >
          <UiInput
            :id="id"
            v-model="form.name"
            :described-by="describedBy"
            :invalid="invalid"
            placeholder="bijv. Werkvoorbereider"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Soort"
          :hint="isNew ? undefined : 'De soort ligt vast na het aanmaken.'"
        >
          <UiSelect
            :id="id"
            :model-value="form.kind"
            :described-by="describedBy"
            :options="kindOptions"
            :disabled="!isNew"
            @update:model-value="setKind"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Omschrijving"
          :error="saving.fieldError('description')"
        >
          <UiInput
            :id="id"
            v-model="form.description"
            :described-by="describedBy"
            :invalid="invalid"
            placeholder="Wat doet iemand met deze rol?"
            autocomplete="off"
          />
        </UiField>
        <fieldset class="full rights">
          <legend>Rechten</legend>
          <ul>
            <li
              v-for="right in visibleRights"
              :key="right.key"
            >
              <label class="right">
                <input
                  type="checkbox"
                  :checked="checked.includes(right.key)"
                  :disabled="isLockedFor(right)"
                  :aria-describedby="`right-${right.key}`"
                  @change="toggle(right, ($event.target as HTMLInputElement).checked)"
                >
                <span>
                  <span class="right-label">{{ right.label }}</span>
                  <span
                    :id="`right-${right.key}`"
                    class="hint"
                  >
                    {{ right.description }}
                    <template v-if="right.locked"> Ligt vast.</template>
                    <template v-else-if="requiredBy(right).length > 0"> Nodig voor {{ requiredBy(right).join(', ') }}.</template>
                  </span>
                </span>
              </label>
            </li>
          </ul>
        </fieldset>
        <UiAlert
          v-if="confirmDelete"
          class="full"
          tone="warning"
        >
          De rol wordt verwijderd. Klik nogmaals om te bevestigen.
        </UiAlert>
        <UiAlert
          v-if="generalError"
          class="full"
          tone="error"
        >
          {{ generalError }}
        </UiAlert>
      </UiFormGrid>
    </form>
    <template #actions>
      <UiButton
        v-if="editing && !editing.is_default && !editing.locked"
        :variant="confirmDelete ? 'danger' : 'secondary'"
        :busy="saving.busy.value"
        @click="remove"
      >
        {{ confirmDelete ? 'Ja, verwijderen' : 'Rol verwijderen' }}
      </UiButton>
      <UiButton @click="dialogOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        type="submit"
        form="role-form"
        :busy="saving.busy.value"
      >
        {{ isNew ? 'Toevoegen' : 'Opslaan' }}
      </UiButton>
    </template>
  </UiDialog>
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

.rights {
  min-width: 0;
  margin: 0;
  padding: 0;
  border: 0;
}

.rights legend {
  margin-bottom: 4px;
  padding: 0;
  font-size: 0.875rem;
  font-weight: 500;
}

.rights ul {
  display: grid;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.right {
  display: flex;
  gap: 10px;
  align-items: flex-start;
  min-height: var(--target-min);
  padding: 6px 0;
  cursor: pointer;
}

/* 24px: minimum target size (WCAG 2.5.8), checked by the e2e layout test. */
.right input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.right input:disabled {
  cursor: not-allowed;
}

.right-label {
  display: block;
  font-weight: 500;
}

.right .hint {
  display: block;
  font-size: 0.8125rem;
}
</style>
