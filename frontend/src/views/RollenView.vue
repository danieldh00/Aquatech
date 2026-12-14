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

/** Whether this role can hold the right: a locked right only the fixed role has, and the kind must fit. */
function fits(role: Role, right: Right): boolean {
  return right.kinds.includes(role.kind) || (right.locked && role.rights.includes(right.key))
}

/** Whether a role has the right now, including the rights the stored ones need. */
function has(role: Role, right: Right): boolean {
  return role.locked || role.rights.includes(right.key)
}

/** Whether the box cannot be changed: the fixed role, a locked right, or a right another ticked right needs. */
function matrixLocked(role: Role, right: Right): boolean {
  return savingRoles.value.has(role.id) || role.locked || right.locked || neededBy(right.key, role.rights, catalogue.value.data).length > 0
}

const matrixError = ref<string | null>(null)
/** The roles whose tick is being saved: their boxes stay off, so two quick ticks cannot overwrite each other. */
const savingRoles = ref<ReadonlySet<string>>(new Set())
/** Raised after every save so the boxes are drawn again from the stored rights (also after a refusal). */
const matrixVersion = ref(0)

/** A tick in the matrix is saved at once, with the rights it needs (the server stores the same). */
async function toggleCell(role: Role, right: Right, on: boolean): Promise<void> {
  matrixError.value = null
  savingRoles.value = new Set([...savingRoles.value, role.id])
  const wanted = on ? [...role.rights, right.key] : role.rights.filter((key) => key !== right.key)
  const rights = rightsWithNeeds(wanted, catalogue.value.data).filter(
    (key) => catalogue.value.data.find((item) => item.key === key)?.locked !== true,
  )
  try {
    await updateRole(role.id, { name: role.name, description: role.description, rights })
    notice.value = null
  } catch (error) {
    matrixError.value = errorText(error)
  }
  await reload()
  savingRoles.value = new Set([...savingRoles.value].filter((id) => id !== role.id))
  matrixVersion.value += 1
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

    <UiAlert
      v-if="matrixError"
      tone="error"
    >
      {{ matrixError }}
    </UiAlert>
    <UiCard v-if="roles.length > 0">
      <p class="hint matrix-intro">
        Een vinkje slaat direct op. De beheerder heeft vaste rechten, zodat er altijd iemand kan beheren.
      </p>
      <div class="matrix-wrap">
        <table
          :key="matrixVersion"
          class="matrix"
          aria-label="Rechten per rol"
        >
          <thead>
            <tr>
              <th scope="col">
                Recht
              </th>
              <th
                v-for="role in roles"
                :key="role.id"
                scope="col"
              >
                {{ role.name }}
                <span class="matrix-kind">{{ kindLabel(role.kind) }}</span>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="right in catalogue.data"
              :key="right.key"
            >
              <th scope="row">
                <span class="right-label">{{ right.label }}</span>
                <span class="hint">{{ right.description }}</span>
              </th>
              <td
                v-for="role in roles"
                :key="role.id"
              >
                <input
                  v-if="fits(role, right)"
                  type="checkbox"
                  :checked="has(role, right)"
                  :disabled="matrixLocked(role, right)"
                  :aria-label="`${right.label} voor ${role.name}`"
                  @change="toggleCell(role, right, ($event.target as HTMLInputElement).checked)"
                >
                <span
                  v-else
                  class="muted"
                  aria-hidden="true"
                >–</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </UiCard>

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
.matrix-intro {
  margin: 0 0 12px;
}

.matrix-wrap {
  overflow-x: auto;
}

.matrix {
  width: 100%;
  border-collapse: collapse;
}

.matrix th,
.matrix td {
  padding: 8px 10px;
  border-top: 1px solid var(--color-border);
  vertical-align: top;
  text-align: center;
}

.matrix thead th {
  border-top: 0;
  font-size: 0.75rem;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--color-text-muted);
}

.matrix tbody th {
  min-width: 14rem;
  text-align: left;
  font-weight: 400;
}

.matrix-kind {
  display: block;
  font-weight: 400;
  text-transform: none;
  letter-spacing: 0;
}

.matrix input {
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.matrix thead th {
  min-width: 5.5rem;
  overflow-wrap: normal;
  word-break: normal;
  hyphens: none;
}

@media (width <= 640px) {
  .matrix th,
  .matrix td {
    padding: 6px 2px;
  }

  .matrix thead th {
    min-width: 0;
    font-size: 0.625rem;
    overflow-wrap: anywhere;
  }

  .matrix tbody th {
    min-width: 0;
    font-size: 0.8125rem;
    overflow-wrap: anywhere;
  }

  .matrix .hint,
  .matrix-kind {
    display: none;
  }
}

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
