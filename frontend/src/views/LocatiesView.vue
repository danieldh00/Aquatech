<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import {
  createWarehouseLocation,
  deleteWarehouseLocation,
  fetchWarehouseLocations,
  moveItem,
  renameWarehouseLocation,
  reorderWarehouseLocations,
  type WarehouseLocation,
} from '@/api/warehouseLocations'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Beheer > Locaties (Melding: TAK-0049): the warehouse location codes (40C-1, 20C-1) in walking-route order. The picking
 * list follows this order; drag a row (or use the arrows) to change it. A code in use cannot be deleted; renaming moves
 * the articles and packagings along.
 */

const locations = ref<WarehouseLocation[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const newCode = ref('')
const editingId = ref<string | null>(null)
const editCode = ref('')
const dragIndex = ref<number | null>(null)
const saving = useSubmit()

onMounted(async () => {
  try {
    locations.value = await fetchWarehouseLocations()
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})

/** Runs one change; on success the server's list replaces ours. */
async function change(action: () => Promise<WarehouseLocation[]>, message: string | null): Promise<boolean> {
  notice.value = null
  const ok = await saving.run(async () => {
    locations.value = await action()
  })
  if (ok) notice.value = message
  return ok
}

async function add(): Promise<void> {
  const code = newCode.value.trim()
  if (code === '') return
  if (await change(() => createWarehouseLocation(code), `Locatie ${code} is toegevoegd.`)) newCode.value = ''
}

function startEdit(location: WarehouseLocation): void {
  editingId.value = location.id
  editCode.value = location.code
}

async function saveEdit(location: WarehouseLocation): Promise<void> {
  const code = editCode.value.trim()
  if (code === '' || code === location.code) {
    editingId.value = null
    return
  }
  if (await change(() => renameWarehouseLocation(location.id, code), `Locatie ${location.code} heet nu ${code}.`)) editingId.value = null
}

async function remove(location: WarehouseLocation): Promise<void> {
  await change(() => deleteWarehouseLocation(location.id), `Locatie ${location.code} is verwijderd.`)
}

/** Puts a row at a new place in the route and saves it. */
async function move(from: number, to: number): Promise<void> {
  const moved = moveItem(locations.value, from, to)
  if (moved.every((location, index) => location === locations.value[index])) return
  locations.value = moved
  await change(() => reorderWarehouseLocations(moved.map((location) => location.id)), 'De looproute is opgeslagen.')
}

async function drop(to: number): Promise<void> {
  const from = dragIndex.value
  dragIndex.value = null
  if (from !== null) await move(from, to)
}
</script>

<template>
  <UiPageHeader
    title="Locaties"
    subtitle="De magazijnlocaties in de volgorde van de looproute. De pickinglijst (app en afdruk) sorteert op deze volgorde; sleep een regel of gebruik de pijlen om de route te wijzigen. Een locatie zonder plek in de route komt achteraan, natuurlijk gesorteerd (40C-2 voor 40C-10). Kies de locatie per artikel op het artikelscherm, en eventueel een andere per verpakking."
  />

  <div class="locations">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De locaties konden niet worden geladen: {{ loadError }}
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
      v-if="saving.error.value"
      tone="error"
    >
      {{ saving.error.value }}
    </UiAlert>

    <template v-if="!loading && !loadError">
      <UiCard title="Nieuwe locatie">
        <form
          class="locations__add"
          novalidate
          @submit.prevent="add"
        >
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Code"
            hint="Kort en vrij, bijvoorbeeld 40C-1 of 20C-3."
            :error="saving.fieldError('code')"
          >
            <UiInput
              :id="id"
              v-model="newCode"
              maxlength="30"
              autocomplete="off"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiButton
            type="submit"
            variant="primary"
            :busy="saving.busy.value"
          >
            Toevoegen
          </UiButton>
        </form>
      </UiCard>

      <UiCard title="Looproute">
        <UiEmpty v-if="locations.length === 0">
          Nog geen locaties.
        </UiEmpty>
        <ol
          v-else
          class="locations__list"
        >
          <li
            v-for="(location, index) in locations"
            :key="location.id"
            class="locations__row"
            :class="{ 'locations__row--dragging': dragIndex === index }"
            :draggable="editingId === null"
            @dragstart="dragIndex = index"
            @dragend="dragIndex = null"
            @dragover.prevent
            @drop.prevent="drop(index)"
          >
            <span
              class="locations__nr"
              aria-hidden="true"
            >{{ index + 1 }}</span>
            <template v-if="editingId === location.id">
              <UiInput
                v-model="editCode"
                maxlength="30"
                aria-label="Nieuwe code"
                @keydown.enter.prevent="saveEdit(location)"
              />
              <UiButton
                variant="primary"
                :busy="saving.busy.value"
                @click="saveEdit(location)"
              >
                Opslaan
              </UiButton>
              <UiButton @click="editingId = null">
                Annuleren
              </UiButton>
            </template>
            <template v-else>
              <strong class="locations__code">{{ location.code }}</strong>
              <span class="muted">{{ location.in_use === 0 ? 'ongebruikt' : `${String(location.in_use)} in gebruik` }}</span>
              <span class="locations__actions">
                <UiButton
                  :disabled="index === 0"
                  :aria-label="`${location.code} omhoog`"
                  @click="move(index, index - 1)"
                >
                  ↑
                </UiButton>
                <UiButton
                  :disabled="index === locations.length - 1"
                  :aria-label="`${location.code} omlaag`"
                  @click="move(index, index + 1)"
                >
                  ↓
                </UiButton>
                <UiButton @click="startEdit(location)">
                  Hernoemen
                </UiButton>
                <UiButton
                  variant="danger"
                  :disabled="location.in_use > 0"
                  :title="location.in_use > 0 ? 'In gebruik: verplaats eerst de artikelen' : undefined"
                  @click="remove(location)"
                >
                  Verwijderen
                </UiButton>
              </span>
            </template>
          </li>
        </ol>
      </UiCard>
    </template>
  </div>
</template>

<style scoped>
.locations {
  display: grid;
  gap: 16px;
}

.locations__add {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: 12px;
  align-items: end;
}

.locations__list {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.locations__row {
  display: grid;
  grid-template-columns: 28px minmax(0, 1fr) auto auto;
  gap: 10px;
  align-items: center;
  padding: 6px 10px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  cursor: grab;
}

.locations__row--dragging {
  opacity: 0.5;
}

.locations__nr {
  color: var(--color-muted, #5b6573);
  text-align: right;
}

.locations__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  justify-content: flex-end;
}

@media (max-width: 640px) {
  .locations__row {
    grid-template-columns: 28px minmax(0, 1fr);
  }

  .locations__actions {
    grid-column: 1 / -1;
    justify-content: flex-start;
  }
}
</style>
