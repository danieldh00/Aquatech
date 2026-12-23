<script setup lang="ts">
import { computed } from 'vue'
import { LOOSE_LABOUR_KEY, TRAVEL_KEY } from '@/api/quote-installation'
import { SECTION_LABELS, SECTIONS } from '@/api/quotes'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import { formatCents } from '@/utils/money'
import { contentText } from './post-contents'
import { useQuoteEditorContext } from './useQuoteEditor'

/** "Wat de klant ziet": names and amounts, and the contents of a post that is set to show them, as on the PDF and the digital quote. */
const { amountOf, filledLines, form, installation, preview, quote, totals } = useQuoteEditorContext()
const { customerView, looseLabour, result, work } = installation

const rows = computed(() => SECTIONS.map((section) => ({
  section,
  lines: [
    ...filledLines.value.filter((line) => line.section === section).map((line) => ({
      key: String(line.id), name: `${line.optional ? 'Optie: ' : ''}${line.description}`,
      quantity: line.post === null ? `${line.quantity} ${line.unit}`.trim() : '', amount: amountOf(line),
      contents: line.post?.show_contents ? (preview.value?.lines[filledLines.value.indexOf(line)]?.contents ?? quote.value?.lines.find((saved) => saved.key === line.key)?.contents ?? []) : [],
    })),
    ...(section === 'arbeid' && looseLabour.value
      ? [{ key: LOOSE_LABOUR_KEY, name: 'Arbeid', quantity: '', amount: looseLabour.value.amount_cents, contents: [] }] : []),
    ...(section === 'overig' && work.mode === 'regel' && (result.value?.travel.amount_cents ?? 0) > 0
      ? [{ key: TRAVEL_KEY, name: 'Reiskosten', quantity: '', amount: result.value?.travel.amount_cents ?? null, contents: [] }] : []),
  ],
})).filter((group) => group.lines.length > 0))
</script>

<template>
  <UiCard title="Wat de klant ziet">
    <p class="qt-sub">
      {{ form.title || quote?.number }}
    </p>
    <template
      v-for="group in rows"
      :key="group.section"
    >
      <h3 class="qt-section-title">
        {{ SECTION_LABELS[group.section] }}
      </h3>
      <dl class="qt-customer">
        <template
          v-for="line in group.lines"
          :key="line.key"
        >
          <dt>{{ line.name }}<span class="qt-sub">{{ line.quantity }}</span><span
            v-for="content in line.contents"
            :key="contentText(content)"
            class="qt-doc-content"
          >{{ contentText(content) }}</span></dt>
          <dd>{{ form.layout === 'totaal' ? '' : formatCents(line.amount) }}</dd>
        </template>
      </dl>
    </template>
    <p
      v-if="rows.length === 0"
      class="qt-sub"
    >
      Nog geen regels.
    </p>
    <dl
      v-if="preview ?? totals"
      class="qt-customer"
    >
      <dt class="qt-strong">
        Totaal excl. btw
      </dt>
      <dd class="qt-strong">
        {{ formatCents(totals?.excl_cents) }}
      </dd>
    </dl>
    <div class="qt-actions">
      <UiButton @click="customerView = false">
        Terug naar de interne regels
      </UiButton>
    </div>
  </UiCard>
</template>
