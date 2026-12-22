<script setup lang="ts">
import { computed, ref } from 'vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { formatCents } from '@/utils/money'
import { formatQuantity } from '@/utils/quantity'
import QuotePartRow from './QuotePartRow.vue'
import { formatHours } from './installation-form'
import { useQuoteEditorContext } from './useQuoteEditor'

/** "Nog in te delen": material and work of the plan that waits for a post (Melding: TAK-0366). Never for the customer. */
const { acting, installation, locked, quote } = useQuoteEditorContext()
const { askPlanUpdate, confirmPlanUpdate, place, placeOptions, planChanges, planOpen, result, selected, selectedParts, suggestPlaces, toggleSelected, work, working } = installation

const NEW = 'nieuw'
const target = ref(NEW)
const name = ref('')
const options = computed(() => [{ value: NEW, label: 'Nieuwe groepsregel' }, ...placeOptions(selectedParts.value)])
/** A post that went away or no longer fits falls back to a new one. */
const chosen = computed({
  get: () => (options.value.some((option) => option.value === target.value) ? target.value : NEW),
  set: (value: string) => { target.value = value },
})

function placeSelected(): void {
  place(selectedParts.value, chosen.value === NEW ? { name: name.value } : { line: chosen.value })
  name.value = ''
}

function remove(key: string): void {
  work.unplaced = work.unplaced.filter((part) => part.key !== key)
}

function toggleAll(on: boolean): void {
  selected.value = on ? new Set(work.unplaced.map((part) => part.key)) : new Set()
}
</script>

<template>
  <UiCard
    v-if="work.unplaced.length > 0 || quote?.plan_id"
    title="Nog in te delen"
  >
    <UiAlert
      v-if="working.error.value"
      tone="error"
    >
      {{ working.error.value }}
    </UiAlert>
    <p class="qt-sub">
      <template v-if="work.unplaced.length > 0 && result">
        {{ result.unplaced.count }} {{ result.unplaced.count === 1 ? 'regel' : 'regels' }} · {{ formatHours(result.unplaced.minutes_hundredths) }} u · {{ formatCents(result.unplaced.amount_cents) }}. De klant ziet dit niet en het telt niet mee in het totaal.
      </template>
      <template v-else>
        Alles is ingedeeld.
      </template>
    </p>
    <div
      v-if="!locked"
      class="qt-actions"
    >
      <UiButton
        v-if="work.unplaced.length > 0"
        :busy="working.busy.value"
        @click="suggestPlaces"
      >
        Voorstel indelen
      </UiButton>
      <UiButton
        v-if="quote?.plan_id"
        :busy="working.busy.value"
        @click="askPlanUpdate"
      >
        Bijwerken uit plan
      </UiButton>
    </div>
    <template v-if="work.unplaced.length > 0">
      <label
        v-if="!locked"
        class="qt-check"
      >
        <input
          type="checkbox"
          :checked="selectedParts.length === work.unplaced.length"
          @change="toggleAll(($event.target as HTMLInputElement).checked)"
        >
        Alles kiezen
      </label>
      <div
        v-for="part in work.unplaced"
        :key="part.key"
        class="qt-unplaced"
      >
        <input
          v-if="!locked"
          type="checkbox"
          :checked="selected.has(part.key)"
          :aria-label="`${part.description} kiezen`"
          @change="toggleSelected(part.key)"
        >
        <QuotePartRow
          :part="part"
          :list="work.unplaced"
          :calc="result?.unplaced.parts[part.key]"
          :targets="placeOptions([part])"
          @remove="remove(part.key)"
          @move="place([part], { line: $event })"
        />
      </div>
      <div
        v-if="selectedParts.length > 0"
        class="qt-place"
      >
        <UiField
          v-slot="{ id }"
          :label="`Plaats ${selectedParts.length} onder groepsregel`"
        >
          <UiSelect
            :id="id"
            v-model="chosen"
            :options="options"
          />
        </UiField>
        <UiField
          v-if="chosen === NEW"
          v-slot="{ id }"
          label="Naam (ziet de klant)"
        >
          <UiInput
            :id="id"
            v-model="name"
          />
        </UiField>
        <UiButton
          variant="primary"
          :disabled="chosen === NEW && name.trim() === ''"
          @click="placeSelected"
        >
          Plaatsen
        </UiButton>
      </div>
    </template>

    <UiDialog
      v-model:open="planOpen"
      title="Bijwerken uit plan"
    >
      <p v-if="planChanges?.length === 0">
        Het plan is niet veranderd sinds de vorige keer.
      </p>
      <template v-else>
        <p>Dit is er veranderd. Nieuw of extra materiaal komt in "Nog in te delen". Je posten, bedragen en indeling blijven staan.</p>
        <ul class="qt-list-plain">
          <li
            v-for="change in planChanges ?? []"
            :key="change.plan_key"
          >
            {{ change.description }}: {{ formatQuantity(change.before) }} wordt {{ formatQuantity(change.after) }} {{ change.unit }}
          </li>
        </ul>
        <p v-if="quote?.status === 'verzonden'">
          De offerte gaat terug naar concept. Verstuur hem daarna opnieuw.
        </p>
      </template>
      <UiAlert
        v-if="acting.error.value"
        tone="error"
      >
        {{ acting.error.value }}
      </UiAlert>
      <template #actions>
        <UiButton @click="planOpen = false">
          {{ planChanges?.length === 0 ? 'Sluiten' : 'Annuleren' }}
        </UiButton>
        <UiButton
          v-if="planChanges?.length !== 0"
          variant="primary"
          :busy="acting.busy.value"
          @click="confirmPlanUpdate"
        >
          Bijwerken
        </UiButton>
      </template>
    </UiDialog>
  </UiCard>
</template>
