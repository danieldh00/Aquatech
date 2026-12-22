<script setup lang="ts">
import { computed, ref } from 'vue'

import { createRole, deleteRole, updateRole, type Right, type RightsCatalogue, type Role } from '@/api/team'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { neededBy, rightsWithNeeds } from '@/utils/rights'
import { summaryOf, withRight } from '@/utils/role-rights'

import RoleRightsMatrix from './RoleRightsMatrix.vue'

/** One role on one page (option A, ADR 0168): a level per domain, sensitive data and a summary in words. */
const props = defineProps<{ role: Role | null; catalogue: RightsCatalogue }>()

const emit = defineEmits<{ close: []; saved: [message: string] }>()

const STAFF = 'medewerker'

const form = ref({ name: props.role?.name ?? '', description: props.role?.description ?? '', kind: props.role?.kind ?? STAFF })
const rights = ref<string[]>(rightsWithNeeds(props.role?.rights ?? [], props.catalogue.data))
const template = ref('')
const saving = useSubmit()
const confirmDelete = ref(false)

const isStaff = computed(() => form.value.kind === STAFF)
const kindOptions = computed(() => Object.entries(props.catalogue.kinds).map(([value, label]) => ({ value, label })))
const templateOptions = computed(() => [
  { value: '', label: 'Kies een sjabloon…' },
  ...props.catalogue.templates.map((item) => ({ value: item.key, label: item.label })),
])

const customerRights = computed(() => props.catalogue.data.filter((right) => right.kinds.includes(form.value.kind)))
const switches = computed(() => props.catalogue.data.filter((right) => right.type === 'gegevens'))
const mobileApp = computed(() => props.catalogue.data.filter((right) => right.type === 'mobiel' && right.domain === null))
const summary = computed(() => summaryOf(rights.value, props.catalogue))

/** Labels of the chosen rights for which this data is needed; then the switch stays on. */
function requiredBy(right: Right): string[] {
  return neededBy(right.key, rights.value, props.catalogue.data)
    .map((key) => props.catalogue.data.find((item) => item.key === key)?.label ?? key)
}

function toggle(right: Right, event: Event): void {
  rights.value = withRight(right.key, (event.target as HTMLInputElement).checked, rights.value, props.catalogue)
}

/** Another kind of role has other rights, so the choices start again. */
function setKind(kind: string): void {
  form.value.kind = kind
  rights.value = []
  template.value = ''
}

function applyTemplate(key: string): void {
  template.value = key
  const chosen = props.catalogue.templates.find((item) => item.key === key)
  if (chosen !== undefined) rights.value = rightsWithNeeds(chosen.rights, props.catalogue.data)
}

const generalError = computed(() => {
  const field = saving.fieldError('rights') ?? saving.fieldError('role') ?? saving.fieldError('kind')
  if (field !== undefined) return field
  const shownAtField = ['name', 'description'].some((name) => saving.fieldError(name) !== undefined)
  return shownAtField ? null : saving.error.value
})

async function submit(): Promise<void> {
  const role = props.role
  const name = form.value.name
  const input = { name, description: form.value.description.trim() === '' ? null : form.value.description, rights: rights.value }
  const ok = await saving.run(async () => {
    if (role === null) await createRole({ ...input, kind: form.value.kind })
    else await updateRole(role.id, input)
  })
  if (ok) emit('saved', role === null ? `De rol ${name.trim()} is toegevoegd.` : `De rol ${name.trim()} is opgeslagen.`)
}

async function remove(): Promise<void> {
  const role = props.role
  if (role === null) return
  if (!confirmDelete.value) {
    confirmDelete.value = true
    return
  }
  const ok = await saving.run(() => deleteRole(role.id))
  confirmDelete.value = false
  if (ok) emit('saved', `De rol ${role.name} is verwijderd.`)
}
</script>

<template>
  <UiPageHeader
    :title="role === null ? 'Nieuwe rol' : `Rol: ${role.name}`"
    :subtitle="isStaff ? 'Kies per domein een niveau. Extra acties kunnen vanaf Bewerken.' : 'Een klantrol kan alleen klantrechten krijgen.'"
  >
    <template #actions>
      <UiButton @click="emit('close')">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        type="submit"
        form="role-form"
        :busy="saving.busy.value"
      >
        {{ role === null ? 'Toevoegen' : 'Opslaan' }}
      </UiButton>
    </template>
  </UiPageHeader>

  <form
    id="role-form"
    class="re"
    novalidate
    @submit.prevent="submit"
  >
    <UiAlert
      v-if="generalError"
      tone="error"
    >
      {{ generalError }}
    </UiAlert>
    <UiCard>
      <div class="re-basis">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Naam"
          required
          :error="saving.fieldError('name')"
        >
          <UiInput
            :id="id"
            v-model="form.name"
            name="name"
            :described-by="describedBy"
            :invalid="invalid"
            placeholder="bijv. Werkvoorbereider"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="re-wide"
          label="Omschrijving"
          :error="saving.fieldError('description')"
        >
          <UiInput
            :id="id"
            v-model="form.description"
            name="description"
            :described-by="describedBy"
            :invalid="invalid"
            placeholder="Wat doet iemand met deze rol?"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-if="role === null"
          v-slot="{ id }"
          label="Soort"
        >
          <UiSelect
            :id="id"
            name="kind"
            :model-value="form.kind"
            :options="kindOptions"
            @update:model-value="setKind"
          />
        </UiField>
        <UiField
          v-if="isStaff"
          v-slot="{ id }"
          label="Begin vanaf sjabloon"
        >
          <UiSelect
            :id="id"
            name="template"
            :model-value="template"
            :options="templateOptions"
            @update:model-value="applyTemplate"
          />
        </UiField>
      </div>
    </UiCard>

    <div
      v-if="isStaff"
      class="re-columns"
    >
      <UiCard>
        <RoleRightsMatrix
          v-model="rights"
          :catalogue="catalogue"
        />
      </UiCard>
      <div class="re-side">
        <UiCard title="Gevoelige gegevens">
          <p class="hint">
            Los van de domeinen. Staat een groep uit, dan laat de server die velden weg, ook in exports, pdf's en de mobiele app.
          </p>
          <label
            v-for="right in switches"
            :key="right.key"
            class="re-switch"
          >
            <input
              type="checkbox"
              role="switch"
              :name="right.key"
              :checked="rights.includes(right.key)"
              :disabled="requiredBy(right).length > 0"
              @change="toggle(right, $event)"
            >
            <span>
              <b>{{ right.label }}</b>
              <span class="hint">{{ right.description }}</span>
              <span
                v-if="requiredBy(right).length > 0"
                class="hint re-needed"
              >Nodig voor {{ requiredBy(right).join(', ') }}.</span>
            </span>
          </label>
        </UiCard>
        <UiCard title="Mobiele app">
          <label
            v-for="right in mobileApp"
            :key="right.key"
            class="re-switch"
          >
            <input
              type="checkbox"
              role="switch"
              :name="right.key"
              :checked="rights.includes(right.key)"
              @change="toggle(right, $event)"
            >
            <span>
              <b>{{ right.label }}</b>
              <span class="hint">{{ right.description }} Kies per domein bij Mobiel welke schermen erin staan.</span>
            </span>
          </label>
        </UiCard>
        <UiCard title="Samenvatting">
          <dl class="re-summary">
            <dt>Mag</dt>
            <dd v-if="summary.may.length === 0">
              Nog niets.
            </dd>
            <dd
              v-for="line in summary.may"
              :key="line.label"
            >
              <i>{{ line.label }}:</i> {{ line.names.join(', ') }}
            </dd>
            <template v-if="summary.mayNot.length > 0">
              <dt>Mag niet openen</dt>
              <dd>{{ summary.mayNot.join(', ') }}</dd>
            </template>
            <template v-if="summary.hidden.length > 0">
              <dt>Ziet niet</dt>
              <dd>{{ summary.hidden.join(', ') }}</dd>
            </template>
          </dl>
          <p
            v-if="role"
            class="hint"
          >
            {{ role.users_count === 1 ? '1 gebruiker heeft' : `${role.users_count} gebruikers hebben` }} deze rol.
          </p>
        </UiCard>
      </div>
    </div>

    <UiCard
      v-else
      title="Rechten"
    >
      <label
        v-for="right in customerRights"
        :key="right.key"
        class="re-switch"
      >
        <input
          type="checkbox"
          role="switch"
          :name="right.key"
          :checked="rights.includes(right.key)"
          @change="toggle(right, $event)"
        >
        <span>
          <b>{{ right.label }}</b>
          <span class="hint">{{ right.description }}</span>
        </span>
      </label>
    </UiCard>

    <div
      v-if="role && !role.is_default && !role.locked"
      class="re-delete"
    >
      <UiAlert
        v-if="confirmDelete"
        tone="warning"
      >
        De rol wordt verwijderd. Klik nogmaals om te bevestigen.
      </UiAlert>
      <UiButton
        :variant="confirmDelete ? 'danger' : 'secondary'"
        :busy="saving.busy.value"
        @click="remove"
      >
        {{ confirmDelete ? 'Ja, verwijderen' : 'Rol verwijderen' }}
      </UiButton>
    </div>
  </form>
</template>

<style scoped>
.re,
.re-side {
  display: grid;
  gap: 16px;
  align-content: start;
}

.re-basis {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 12px;
}

.re-wide {
  grid-column: span 2;
}

.re-columns {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 280px;
  gap: 16px;
  align-items: start;
}

.re-switch {
  display: flex;
  gap: 10px;
  align-items: flex-start;
  padding: 10px 0;
  cursor: pointer;
}

.re-switch + .re-switch {
  border-top: 1px solid var(--color-border);
}

.re-switch input {
  position: relative;
  flex: none;
  width: 40px;
  height: 24px;
  margin: 0;
  border-radius: 12px;
  background: var(--color-text-muted);
  appearance: none;
  cursor: inherit;
}

.re-switch input::after {
  position: absolute;
  top: 3px;
  left: 3px;
  width: 18px;
  height: 18px;
  border-radius: 50%;
  background: var(--color-surface);
  content: '';
}

.re-switch input:checked {
  background: var(--at-green);
}

.re-switch input:checked::after {
  left: 19px;
}

.re-switch input:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.re-switch b,
.re-switch .hint {
  display: block;
}

.re-switch .hint {
  font-size: 0.8125rem;
}

.re-needed {
  font-style: italic;
}

.re-summary {
  margin: 0;
}

.re-summary dt {
  margin-top: 8px;
  font-weight: 600;
}

.re-summary dd {
  margin: 2px 0 0;
}

.re-delete {
  display: grid;
  gap: 8px;
  justify-items: start;
}

@media (width <= 1180px) {
  .re-columns {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (width <= 640px) {
  .re-wide {
    grid-column: auto;
  }
}
</style>
