<script setup lang="ts">
import { computed, ref } from 'vue'

import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'

import GardenPreview from './GardenPreview.vue'
import { gardenAreas, sizeErrors, type ExtraKind, type GardenForm, type GardenShape } from './garden'

/** Second step: the sizes of the garden, with a drawing that follows. */
const form = defineModel<GardenForm>({ required: true })
const emit = defineEmits<{ next: [] }>()

const shapes: { key: GardenShape; title: string; path: string }[] = [
  { key: 'rechthoek', title: 'Rechthoek', path: 'M2 3H34V25H2Z' },
  { key: 'l-vorm', title: 'L-vorm', path: 'M2 3H18V13H34V25H2Z' },
  { key: 'huis', title: 'Om het huis', path: 'M2 3H12V15H24V3H34V25H2Z' },
]
const extras: { key: ExtraKind; label: string; start: string }[] = [
  { key: 'border', label: 'Border, diepte (m)', start: '1' },
  { key: 'haag', label: 'Haag, diepte (m)', start: '0,6' },
  { key: 'terras', label: 'Terras, diepte (m)', start: '3' },
]
const names: Record<ExtraKind, string> = { border: 'Border', haag: 'Haag', terras: 'Terras' }

const errors = computed(() => sizeErrors(form.value))
const areas = computed(() => gardenAreas(form.value))
const inner = computed(() => (form.value.shape === 'huis'
  ? { width: 'Breedte huis (m)', length: 'Diepte huis (m)' }
  : { width: 'Breedte hoek die ontbreekt (m)', length: 'Lengte hoek die ontbreekt (m)' }))
const absent = computed(() => extras.filter((extra) => form.value.extras[extra.key] === null))
const adding = ref(false)

function add(extra: { key: ExtraKind; start: string }): void {
  form.value.extras[extra.key] = extra.start
  adding.value = false
}
</script>

<template>
  <form
    class="guest-step"
    novalidate
    @submit.prevent="areas && emit('next')"
  >
    <div class="guest-main">
      <h1 tabindex="-1">Hoe groot is je gazon?</h1>
      <fieldset
        class="guest-shapes"
        aria-label="Vorm van je gazon"
      >
        <label
          v-for="shape in shapes"
          :key="shape.key"
          class="guest-shape"
        >
          <input
            v-model="form.shape"
            type="radio"
            name="vorm"
            :value="shape.key"
          >
          <svg
            viewBox="0 0 36 28"
            aria-hidden="true"
          ><path :d="shape.path" /></svg>
          {{ shape.title }}
        </label>
      </fieldset>
      <div class="guest-fields">
        <UiField
          v-slot="field"
          label="Breedte (m)"
          :error="errors.width"
        >
          <UiInput
            v-bind="field"
            v-model="form.width"
            inputmode="decimal"
          />
        </UiField>
        <UiField
          v-slot="field"
          label="Lengte (m)"
          :error="errors.length"
        >
          <UiInput
            v-bind="field"
            v-model="form.length"
            inputmode="decimal"
          />
        </UiField>
      </div>
      <div
        v-if="form.shape !== 'rechthoek'"
        class="guest-fields"
      >
        <UiField
          v-slot="field"
          :label="inner.width"
          :error="errors.innerWidth"
        >
          <UiInput
            v-bind="field"
            v-model="form.innerWidth"
            inputmode="decimal"
          />
        </UiField>
        <UiField
          v-slot="field"
          :label="inner.length"
          :error="errors.innerLength"
        >
          <UiInput
            v-bind="field"
            v-model="form.innerLength"
            inputmode="decimal"
          />
        </UiField>
      </div>
      <GardenPreview
        v-if="areas"
        :areas="areas"
        :width="form.width"
        :length="form.length"
      />
      <template
        v-for="extra in extras"
        :key="extra.key"
      >
        <div
          v-if="form.extras[extra.key] !== null"
          class="guest-extra"
        >
          <UiField
            v-slot="field"
            :label="extra.label"
            :error="errors[extra.key]"
          >
            <UiInput
              v-bind="field"
              :model-value="form.extras[extra.key] ?? ''"
              inputmode="decimal"
              @update:model-value="form.extras[extra.key] = $event"
            />
          </UiField>
          <button
            class="guest-link"
            type="button"
            :aria-label="`Weg: ${names[extra.key]}`"
            @click="form.extras[extra.key] = null"
          >
            Weg
          </button>
        </div>
      </template>
      <div
        v-if="adding"
        class="guest-fields"
      >
        <button
          v-for="extra in absent"
          :key="extra.key"
          class="guest-button"
          type="button"
          @click="add(extra)"
        >
          {{ names[extra.key] }}
        </button>
      </div>
      <button
        v-else-if="absent.length > 0"
        class="guest-button"
        type="button"
        @click="adding = true"
      >
        + Border, terras of haag toevoegen
      </button>
    </div>
    <div class="guest-foot">
      <button
        class="guest-button guest-button--primary"
        type="submit"
        :disabled="!areas"
      >
        Verder
      </button>
    </div>
  </form>
</template>
