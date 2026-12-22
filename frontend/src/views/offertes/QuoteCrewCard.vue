<script setup lang="ts">
import { computed, ref } from 'vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { formatCents } from '@/utils/money'
import { useQuoteEditorContext } from './useQuoteEditor'

/** "Ploeg": who really does the job and what that costs. Never in the price; only for whoever sees the nacalculatie. */
const { installation, locked } = useQuoteEditorContext()
const { addCompany, addHelper, result, seesCrew, settings, work } = installation

const crew = computed(() => result.value?.own_crew_result)
const NEW = ''
const helperChoice = ref(NEW)
const helperOptions = computed(() => [{ value: NEW, label: 'Nieuwe hulp' }, ...(settings.value?.helpers ?? []).map((helper) => ({ value: helper.key, label: helper.name }))])
const priceKinds = [{ value: 'vast', label: 'Vast bedrag' }, { value: 'uur', label: 'Per uur' }]
</script>

<template>
  <UiCard
    v-if="seesCrew"
    title="Ploeg"
  >
    <UiPill tone="neutral">
      Alleen intern
    </UiPill>
    <p class="qt-sub">
      Jijzelf bent er altijd. Hulp en ingehuurde bedrijven veranderen de dagen, kosten en marge, nooit de prijs voor de klant.
    </p>
    <div
      v-for="(helper, index) in work.helpers"
      :key="helper.key"
      class="qt-crew"
    >
      <UiField
        v-slot="{ id }"
        label="Hulp"
      >
        <UiInput
          :id="id"
          v-model="helper.name"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        label="Kosten per uur"
      >
        <UiInput
          :id="id"
          v-model="helper.rate"
          inputmode="decimal"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        label="Tempo (%)"
      >
        <UiInput
          :id="id"
          v-model="helper.tempo"
          inputmode="numeric"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        label="Dagen (leeg = alle)"
      >
        <UiInput
          :id="id"
          v-model="helper.days"
          inputmode="numeric"
        />
      </UiField>
      <UiButton
        class="qt-line-remove"
        variant="ghost"
        :aria-label="`${helper.name || 'Hulp'} verwijderen`"
        @click="work.helpers.splice(index, 1)"
      >
        ×
      </UiButton>
    </div>
    <div
      v-for="(company, index) in work.companies"
      :key="company.key"
      class="qt-crew"
    >
      <UiField
        v-slot="{ id }"
        label="Bedrijf"
      >
        <UiInput
          :id="id"
          v-model="company.name"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        label="Prijs"
      >
        <UiSelect
          :id="id"
          :model-value="company.hourly ? 'uur' : 'vast'"
          :options="priceKinds"
          @update:model-value="company.hourly = $event === 'uur'"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        :label="company.hourly ? 'Tarief per uur' : 'Bedrag excl.'"
      >
        <UiInput
          :id="id"
          v-model="company.amount"
          inputmode="decimal"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        label="Uren overgenomen"
      >
        <UiInput
          :id="id"
          v-model="company.hours"
          inputmode="decimal"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        label="Reiskosten"
      >
        <UiInput
          :id="id"
          v-model="company.travel"
          inputmode="decimal"
        />
      </UiField>
      <UiButton
        class="qt-line-remove"
        variant="ghost"
        :aria-label="`${company.name || 'Bedrijf'} verwijderen`"
        @click="work.companies.splice(index, 1)"
      >
        ×
      </UiButton>
    </div>
    <div
      v-if="!locked"
      class="qt-place"
    >
      <UiField
        v-if="helperOptions.length > 1"
        v-slot="{ id }"
        label="Hulp kiezen"
      >
        <UiSelect
          :id="id"
          v-model="helperChoice"
          :options="helperOptions"
        />
      </UiField>
      <UiButton @click="addHelper(helperChoice)">
        + Hulp
      </UiButton>
      <UiButton @click="addCompany">
        + Bedrijf inhuren
      </UiButton>
    </div>
    <div
      v-if="crew"
      class="qt-margin-cards"
    >
      <div>
        <span>Dagen</span>
        <b>{{ crew.days }}</b>
      </div>
      <div>
        <span>Prijs arbeid en reis</span>
        <b>{{ formatCents(crew.price_cents) }}</b>
      </div>
      <div>
        <span>Kosten</span>
        <b>{{ formatCents(crew.cost_cents) }}</b>
      </div>
      <div>
        <span>Marge</span>
        <b :class="{ 'qt-low': crew.margin_cents < 0 }">{{ formatCents(crew.margin_cents) }}</b>
      </div>
    </div>
    <p
      v-if="result?.crew_prices"
      class="qt-sub"
    >
      Prijs met een andere rekenploeg:
      <template
        v-for="(other, index) in result.crew_prices"
        :key="other.installers"
      >
        {{ index > 0 ? ' · ' : '' }}{{ other.installers }} {{ other.installers === 1 ? 'monteur' : 'monteurs' }} {{ formatCents(other.price_cents) }} ({{ other.days }} {{ other.days === 1 ? 'dag' : 'dagen' }})
      </template>
    </p>
  </UiCard>
</template>
