<script setup lang="ts">
import { ref } from 'vue'

import { addSeriesVariant, readMissingVariants, stockVariant, unstockVariant, type MissingVariant, type SpecGridRow, type UnstockedVariant } from '@/api/specifications'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Which variants of the series stand in the PDFs of a main product but not under it (Melding: TAK-0639). "Toevoegen" makes
 * the variant, "Niet voeren" keeps it from being reported again and "Toch voeren" takes that back. The block "Specificaties"
 * calls `read` after it read the files; the same box shows nothing when nothing is missing.
 */

const props = defineProps<{
  groupId: string
  /** The block is reading or saving. */
  disabled: boolean
}>()
const emit = defineEmits<{ added: [row: SpecGridRow] }>()

const missing = ref<MissingVariant[]>([])
const unstocked = ref<UnstockedVariant[]>([])
const acting = useSubmit()
/** The name whose button is busy. */
const busyWith = ref('')

async function read(): Promise<void> {
  const found = await readMissingVariants(props.groupId)
  missing.value = found.missing
  unstocked.value = found.unstocked
}

defineExpose({ read })

function drop(variant: MissingVariant): void {
  missing.value = missing.value.filter(({ name }) => name !== variant.name)
}

async function add(variant: MissingVariant): Promise<void> {
  busyWith.value = variant.name
  await acting.run(async () => {
    const row = await addSeriesVariant(props.groupId, variant.name)
    drop(variant)
    emit('added', row)
  })
}

/** What was reported is kept here, so "Toch voeren" puts it back with its source. */
const reported = new Map<string, MissingVariant>()

async function skip(variant: MissingVariant): Promise<void> {
  busyWith.value = variant.name
  await acting.run(async () => {
    const stored = await unstockVariant(props.groupId, variant.name)
    reported.set(stored.id, variant)
    drop(variant)
    unstocked.value = [...unstocked.value, stored]
  })
}

async function restore(variant: UnstockedVariant): Promise<void> {
  busyWith.value = variant.name
  await acting.run(async () => {
    await stockVariant(props.groupId, variant.id)
    unstocked.value = unstocked.value.filter(({ id }) => id !== variant.id)
    missing.value = [...missing.value, reported.get(variant.id) ?? { name: variant.name, source: '', doubt: '' }]
  })
}
</script>

<template>
  <section
    v-if="missing.length > 0 || unstocked.length > 0"
    class="missing-variants"
    aria-label="Varianten uit de PDF"
  >
    <UiAlert
      v-if="acting.error.value"
      tone="error"
    >
      {{ acting.error.value }}
    </UiAlert>
    <template v-if="missing.length > 0">
      <UiHelp text="Toevoegen maakt de variant onder dit hoofdproduct en vult de kenmerken uit de PDF in als voorstel. Hij komt pas in de webshop als je de artikelcode en de prijs invult en hem aanzet. Niet voeren onthoudt je keuze: de variant wordt bij dit product niet meer gemeld.">
        <strong>{{ missing.length === 1 ? '1 variant uit deze PDF staat' : `${String(missing.length)} varianten uit deze PDF staan` }} nog niet in het systeem</strong>
      </UiHelp>
      <ul class="missing-variants__list">
        <li
          v-for="variant in missing"
          :key="variant.name"
          class="missing-variants__row"
        >
          <span class="missing-variants__name">
            {{ variant.name }}
            <UiPill
              v-if="variant.doubt !== ''"
              tone="warning"
            >Controleer</UiPill>
            <small
              v-if="variant.doubt !== '' || variant.source !== ''"
              class="muted"
            >{{ variant.doubt || `Uit PDF ${variant.source}` }}</small>
          </span>
          <span class="missing-variants__actions">
            <UiButton
              :aria-label="`${variant.name} toevoegen`"
              :busy="acting.busy.value && busyWith === variant.name"
              :disabled="disabled || acting.busy.value"
              @click="add(variant)"
            >
              Toevoegen
            </UiButton>
            <UiButton
              variant="ghost"
              :aria-label="`${variant.name} niet voeren`"
              :disabled="disabled || acting.busy.value"
              @click="skip(variant)"
            >
              Niet voeren
            </UiButton>
          </span>
        </li>
      </ul>
    </template>
    <details v-if="unstocked.length > 0">
      <summary>{{ unstocked.length === 1 ? '1 variant wordt' : `${String(unstocked.length)} varianten worden` }} niet gevoerd</summary>
      <ul class="missing-variants__list">
        <li
          v-for="variant in unstocked"
          :key="variant.id"
          class="missing-variants__row"
        >
          <span class="missing-variants__name">{{ variant.name }}</span>
          <UiButton
            variant="ghost"
            :aria-label="`${variant.name} toch voeren`"
            :busy="acting.busy.value && busyWith === variant.name"
            :disabled="disabled || acting.busy.value"
            @click="restore(variant)"
          >
            Toch voeren
          </UiButton>
        </li>
      </ul>
    </details>
  </section>
</template>

<style scoped>
.missing-variants {
  display: grid;
  gap: 8px;
  margin-bottom: 16px;
  padding: 12px;
  border: 1px solid var(--at-teal);
  border-radius: var(--radius-sm);
  background: color-mix(in srgb, var(--at-teal) 10%, var(--color-surface));
}

.missing-variants__list {
  margin: 0;
  padding: 0;
  list-style: none;
}

.missing-variants__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 4px 12px;
  padding: 4px 0;
}

.missing-variants__row + .missing-variants__row {
  border-top: 1px solid var(--color-border);
}

.missing-variants__name {
  display: inline-flex;
  flex: 1 1 200px;
  flex-wrap: wrap;
  align-items: center;
  gap: 2px 8px;
  min-width: 0;
  overflow-wrap: anywhere;
}

.missing-variants__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.missing-variants summary {
  cursor: pointer;
}
</style>
