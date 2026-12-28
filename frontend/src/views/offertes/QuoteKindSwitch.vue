<script setup lang="ts">
import { QUOTE_KIND_LABELS, QUOTE_KINDS } from '@/api/quote-installation'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import { useQuoteEditorContext } from './useQuoteEditor'

/** "Soort offerte": Handel or Installatie, with the questions a change asks (Melding: TAK-0360). */
const { form, installation, locked } = useQuoteEditorContext()
const { askPrices, cancelKind, chooseKind, finishKind, kindRemoves, kindStep, kindTarget, working } = installation

/**
 * After the click event: the browser puts the old dot back when a click is prevented, also when the kind changed
 * during the event. Then the dot would stay on the old kind.
 */
function choose(kind: (typeof QUOTE_KINDS)[number]): void {
  setTimeout(() => { chooseKind(kind) })
}
</script>

<template>
  <fieldset
    class="qt-kind"
    :disabled="locked"
  >
    <legend>Soort offerte</legend>
    <label
      v-for="kind in QUOTE_KINDS"
      :key="kind"
      class="qt-kind__choice"
      :class="{ 'qt-kind__choice--on': form.kind === kind }"
    >
      <input
        type="radio"
        name="soort-offerte"
        :value="kind"
        :checked="form.kind === kind"
        @click.prevent="choose(kind)"
      >
      {{ QUOTE_KIND_LABELS[kind] }}
    </label>
  </fieldset>

  <UiDialog
    :open="kindStep === 'remove'"
    title="Naar een offerte Handel?"
    @update:open="cancelKind"
  >
    <p>Een offerte Handel heeft alleen artikelregels. Deze regels worden verwijderd.</p>
    <ul class="qt-list-plain">
      <li
        v-for="name in kindRemoves"
        :key="name"
      >
        {{ name }}
      </li>
    </ul>
    <template #actions>
      <UiButton @click="cancelKind">
        Annuleren
      </UiButton>
      <UiButton
        variant="danger"
        @click="askPrices"
      >
        Verwijderen
      </UiButton>
    </template>
  </UiDialog>

  <UiDialog
    :open="kindStep === 'prices'"
    title="Prijzen opnieuw berekenen?"
    @update:open="cancelKind"
  >
    <p>De artikelprijzen kunnen per {{ kindTarget === form.kind ? 'klant' : 'soort offerte' }} verschillen. Prijzen die je zelf hebt getypt blijven staan.</p>
    <UiAlert
      v-if="working.error.value"
      tone="error"
    >
      {{ working.error.value }}
    </UiAlert>
    <template #actions>
      <UiButton
        v-if="kindTarget !== form.kind"
        @click="cancelKind"
      >
        Annuleren
      </UiButton>
      <UiButton
        :busy="working.busy.value"
        @click="finishKind(false)"
      >
        Nee
      </UiButton>
      <UiButton
        variant="primary"
        :busy="working.busy.value"
        @click="finishKind(true)"
      >
        Ja
      </UiButton>
    </template>
  </UiDialog>
</template>
