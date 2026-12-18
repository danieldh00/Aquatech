<script setup lang="ts">
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useWorkOrderEditorContext } from './useWorkOrderEditor'

/** The dialogs of the work order screen: delete, wipe and take over the material again. */
const { acting, askNumber, confirmDelete, confirmMaterials, confirmWipe, reMaterials, remove, typedNumber, wipe, workOrder } = useWorkOrderEditorContext()
</script>

<template>
  <UiDialog
    v-model:open="confirmDelete"
    title="Werkorder verwijderen?"
  >
    <p>De werkorder verdwijnt uit de lijst. Het nummer komt niet terug; iemand met het recht Planning kan hem terugzetten.</p>
    <UiField
      v-if="askNumber"
      v-slot="{ id: fieldId, describedBy }"
      :label="`Er zijn uren of materiaal geboekt. Typ ${workOrder?.number ?? 'het nummer'} om te bevestigen`"
    >
      <UiInput
        :id="fieldId"
        v-model="typedNumber"
        :described-by="describedBy"
        autocomplete="off"
      />
    </UiField>
    <UiAlert
      v-if="acting.error.value"
      tone="error"
    >
      {{ acting.error.value }}
    </UiAlert>
    <template #actions>
      <UiButton @click="confirmDelete = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="danger"
        :busy="acting.busy.value"
        @click="remove"
      >
        Verwijderen
      </UiButton>
    </template>
  </UiDialog>
  <UiDialog
    v-model:open="confirmWipe"
    title="Werkorder definitief wissen?"
  >
    <p>Werkorder {{ workOrder?.number }} wordt definitief gewist, inclusief klantgegevens, foto's, uren en materiaal. Dit kan niet ongedaan worden gemaakt. Het nummer komt niet terug.</p>
    <template #actions>
      <UiButton @click="confirmWipe = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="danger"
        :busy="acting.busy.value"
        @click="wipe"
      >
        Definitief wissen
      </UiButton>
    </template>
  </UiDialog>
  <UiDialog
    v-model:open="confirmMaterials"
    title="Materialen opnieuw uit de offerte?"
  >
    <p>De materiaallijst wordt opnieuw uit de offerte overgenomen. Eigen wijzigingen en afvinkingen in de materialen gaan verloren.</p>
    <template #actions>
      <UiButton @click="confirmMaterials = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="danger"
        :busy="acting.busy.value"
        @click="reMaterials"
      >
        Overnemen
      </UiButton>
    </template>
  </UiDialog>
</template>
