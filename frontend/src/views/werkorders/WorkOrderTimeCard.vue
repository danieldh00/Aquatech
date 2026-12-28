<script setup lang="ts">
import { computed } from 'vue'

import UiAlert from '@/components/ui/UiAlert.vue'
import UiFoldCard from '@/components/ui/UiFoldCard.vue'
import UiField from '@/components/ui/UiField.vue'

import { hoursLabel, jobTime, preparedLine } from './job-time'
import { useWorkOrderEditorContext } from './useWorkOrderEditor'
import WorkOrderNumber from './WorkOrderNumber.vue'

/**
 * Block Tijd en werkplaats (Melding: TAK-0411, TAK-0417): how the expected hours split into the workshop and the site,
 * the travel, and what is prepared in the workshop. The Beheerder types the time; only for our own people, no amounts.
 */
const { canTickPost, form, isChangedPart, isWrongPart, materialList, stepList, workOrder, workshopHours } = useWorkOrderEditorContext()

const time = computed(() => jobTime({
  steps: stepList.value, travel: workOrder.value?.data.travel ?? null, workshop_hours: workshopHours.value === null ? null : workshopHours.value / 100,
}, Math.min(20, Number(form.days) || 1)))
const prepared = computed(() => materialList.value.filter((material) => material.prefab))
</script>

<template>
  <UiFoldCard
    part="tijd"
    title="Tijd en werkplaats"
    :summary="`${hoursLabel(time.expected)} uur verwacht, ${hoursLabel(time.workshop)} in de werkplaats`"
    :changed="isChangedPart('tijd')"
    :error="isWrongPart('tijd')"
    right="werkorders.bewerken"
  >
    <div class="wo-tiles">
      <div class="wo-tile">
        <span>Verwachte uren</span>
        <b>{{ hoursLabel(time.expected) }}</b>
      </div>
      <div class="wo-tile">
        <span>In de werkplaats</span>
        <b>{{ hoursLabel(time.workshop) }}</b>
      </div>
      <div class="wo-tile">
        <span>Op locatie</span>
        <b>{{ hoursLabel(time.onsite) }}</b>
      </div>
      <div class="wo-tile">
        <span>Reistijd</span>
        <b>{{ time.travel > 0 ? hoursLabel(time.travel) : '–' }}</b>
      </div>
      <div class="wo-tile">
        <span>Totaal voor de planning</span>
        <b>{{ hoursLabel(time.total) }}</b>
      </div>
    </div>
    <p
      v-if="time.installers > 1"
      class="wo-sub"
    >
      {{ time.installers }} monteurs delen de uren op locatie en reizen samen.
    </p>
    <UiField
      v-if="canTickPost"
      v-slot="{ id, describedBy }"
      class="wo-workshop"
      label="Tijd in werkplaats (u)"
      hint="Deel van de verwachte uren. De offerte verandert niet mee."
    >
      <WorkOrderNumber
        :id="id"
        v-model="workshopHours"
        nullable
        placeholder="0"
        :described-by="describedBy"
      />
    </UiField>
    <UiAlert
      v-if="time.over"
      tone="warning"
    >
      De tijd in de werkplaats is meer dan de verwachte uren. Opslaan kan wel.
    </UiAlert>
    <template v-if="prepared.length > 0 || time.workshop > 0">
      <h3>Voorbereiden in werkplaats{{ time.workshop > 0 ? ` (${hoursLabel(time.workshop)} u)` : '' }}</h3>
      <ul v-if="prepared.length > 0">
        <li
          v-for="material in prepared"
          :key="material.id"
        >
          {{ preparedLine(material) }}
        </li>
      </ul>
      <p
        v-else
        class="wo-sub"
      >
        Vink bij Materialen aan wat Prefab is.
      </p>
    </template>
  </UiFoldCard>
</template>

<style scoped>
.wo-workshop {
  max-width: 280px;
  margin-top: var(--space-3);
}

h3 {
  margin: var(--space-3) 0 var(--space-1);
  font-size: 1rem;
}

ul {
  margin: 0;
  padding-left: 20px;
}
</style>
