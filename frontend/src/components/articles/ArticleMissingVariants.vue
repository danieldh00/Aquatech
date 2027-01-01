<script setup lang="ts">
import { ref } from 'vue'

import { addSeriesVariant, stockVariant, unstockVariant, type MissingVariant, type SeriesVariants, type SpecGridRow, type UnstockedVariant } from '@/api/specifications'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Which variants of the series stand in the PDFs of a main product but not under it (Melding: TAK-0639), at its
 * sub-articles. "Toevoegen" makes the variant, "Niet voeren" keeps it from being reported again and "Toch voeren" takes that
 * back. The block "Specificaties" finds them when it reads the files; without any this shows nothing.
 */

const props = defineProps<{ groupId: string }>()
/** What the last reading found; null before the first one. */
const variants = defineModel<SeriesVariants | null>({ required: true })
const emit = defineEmits<{ added: [row: SpecGridRow] }>()

const acting = useSubmit()
/** The name whose button is busy. */
const busyWith = ref('')
const notice = ref('')

function without(list: MissingVariant[], name: string): MissingVariant[] {
  return list.filter((variant) => variant.name !== name)
}

/** Runs one action on the list that is there now. */
async function act(name: string, action: (found: SeriesVariants) => Promise<SeriesVariants>): Promise<void> {
  if (!variants.value) return
  const found = variants.value
  busyWith.value = name
  notice.value = ''
  await acting.run(async () => {
    variants.value = await action(found)
  })
}

async function add(variant: MissingVariant): Promise<void> {
  await act(variant.name, async (found) => {
    const row = await addSeriesVariant(props.groupId, variant.name)
    notice.value = `${variant.name} is toegevoegd. De kenmerken uit de PDF komen bij "Specificaties"; controleer ze daar en klik op "Opslaan".`
    emit('added', row)
    return { ...found, missing: without(found.missing, variant.name) }
  })
}

/** What was reported is kept here, so "Toch voeren" puts it back with its source. */
const reported = new Map<string, MissingVariant>()

async function skip(variant: MissingVariant): Promise<void> {
  await act(variant.name, async (found) => {
    const stored = await unstockVariant(props.groupId, variant.name)
    reported.set(stored.id, variant)
    return { missing: without(found.missing, variant.name), unstocked: [...found.unstocked, stored] }
  })
}

async function restore(variant: UnstockedVariant): Promise<void> {
  await act(variant.name, async (found) => {
    await stockVariant(props.groupId, variant.id)
    return {
      missing: [...found.missing, reported.get(variant.id) ?? { name: variant.name, source: '', doubt: '' }],
      unstocked: found.unstocked.filter(({ id }) => id !== variant.id),
    }
  })
}
</script>

<template>
  <section
    v-if="variants !== null && (variants.missing.length > 0 || variants.unstocked.length > 0 || notice !== '')"
    class="missing-variants"
    aria-label="Varianten uit de PDF"
  >
    <UiAlert
      v-if="acting.error.value"
      tone="error"
    >
      {{ acting.fieldError('name') ?? acting.error.value }}
    </UiAlert>
    <p
      class="missing-variants__notice"
      role="status"
    >
      {{ notice }}
    </p>
    <template v-if="variants.missing.length > 0">
      <UiHelp text="Toevoegen maakt de variant onder dit hoofdproduct en vult de kenmerken uit de PDF in als voorstel. Hij komt pas in de webshop als je de artikelcode en de prijs invult en hem aanzet. Niet voeren onthoudt je keuze: de variant wordt bij dit product niet meer gemeld.">
        <strong>{{ variants.missing.length === 1 ? '1 variant uit deze PDF staat' : `${String(variants.missing.length)} varianten uit deze PDF staan` }} nog niet in het systeem</strong>
      </UiHelp>
      <ul class="missing-variants__list">
        <li
          v-for="variant in variants.missing"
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
              :disabled="acting.busy.value"
              @click="add(variant)"
            >
              Toevoegen
            </UiButton>
            <UiButton
              variant="ghost"
              :aria-label="`${variant.name} niet voeren`"
              :disabled="acting.busy.value"
              @click="skip(variant)"
            >
              Niet voeren
            </UiButton>
          </span>
        </li>
      </ul>
    </template>
    <details v-if="variants.unstocked.length > 0">
      <summary>{{ variants.unstocked.length === 1 ? '1 variant wordt' : `${String(variants.unstocked.length)} varianten worden` }} niet gevoerd</summary>
      <ul class="missing-variants__list">
        <li
          v-for="variant in variants.unstocked"
          :key="variant.id"
          class="missing-variants__row"
        >
          <span class="missing-variants__name">{{ variant.name }}</span>
          <UiButton
            variant="ghost"
            :aria-label="`${variant.name} toch voeren`"
            :busy="acting.busy.value && busyWith === variant.name"
            :disabled="acting.busy.value"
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
  scroll-margin-top: 80px;
  background: color-mix(in srgb, var(--at-teal) 10%, var(--color-surface));
}

.missing-variants__notice {
  margin: 0;
}

.missing-variants__notice:empty {
  display: none;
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
