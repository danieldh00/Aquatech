<script setup lang="ts">
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useQuoteEditorContext } from './useQuoteEditor'

/** Block Sjabloon of the quote: apply, save or remove a template. */
const { applyTemplate, canManageTemplates, removeTemplate, templateId, templateOptions, templateSaveOpen, templates, templatesOn, templating } = useQuoteEditorContext()
</script>

<template>
  <UiCard
    v-if="templatesOn && (templates.length > 0 || canManageTemplates)"
    title="Sjabloon"
  >
    <UiAlert
      v-if="templating.error.value"
      tone="error"
    >
      {{ templating.error.value }}
    </UiAlert>
    <UiFormGrid :columns="2">
      <UiField
        v-if="templates.length > 0"
        v-slot="{ id, describedBy }"
        label="Sjabloon"
        hint="Voegt de standaardregels toe en vult lege teksten in."
      >
        <UiSelect
          :id="id"
          v-model="templateId"
          :described-by="describedBy"
          :options="templateOptions"
        />
      </UiField>
    </UiFormGrid>
    <div class="qt-actions">
      <UiButton
        v-if="templates.length > 0"
        :disabled="templateId === ''"
        @click="applyTemplate"
      >
        Toepassen
      </UiButton>
      <UiButton
        v-if="canManageTemplates && templateId !== ''"
        variant="danger"
        :busy="templating.busy.value"
        @click="removeTemplate"
      >
        Sjabloon verwijderen
      </UiButton>
      <UiButton
        v-if="canManageTemplates"
        @click="templateSaveOpen = true"
      >
        Deze offerte bewaren als sjabloon
      </UiButton>
    </div>
  </UiCard>
</template>
