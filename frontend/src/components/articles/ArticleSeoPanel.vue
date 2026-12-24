<script lang="ts">
/** The fields a proposal of the AI can fill. */
export type SeoTake = 'title' | 'description' | 'brand' | 'keywords' | 'text'
</script>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import type { SeoSuggestion } from '@/api/articleTerms'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'

import { searchPreview, seoAdvice, type ArticleSeoInput } from './article-seo'

/**
 * What can be better for search engines on this article, an example of the search result, and the proposal of the AI next to
 * the values in the form (Melding: TAK-0463). It changes nothing itself: `take` asks the form to fill one field.
 */
const props = defineProps<{ input: ArticleSeoInput; keywords: string; suggestion: SeoSuggestion | null; saves: number; busy: boolean; error: string | null }>()
const emit = defineEmits<{ suggest: []; take: [field: SeoTake, text: string] }>()

const MAX_KEYWORDS = 500
const advice = computed(() => seoAdvice(props.input))
const preview = computed(() => searchPreview(props.input))
const taken = ref<SeoTake[]>([])
watch(() => props.suggestion, () => { taken.value = [] })
// What was taken over is saved now; only the product text is saved on another card.
watch(() => props.saves, () => { taken.value = taken.value.filter((field) => field === 'text') })

/** The keywords in the form with the new words after them, as far as they fit. */
function merged(added: readonly string[]): string {
  const words = props.keywords.split(',').map((word) => word.trim()).filter((word) => word !== '')
  for (const word of added) {
    if (!words.some((known) => known.toLowerCase() === word.toLowerCase()) && [...words, word].join(', ').length <= MAX_KEYWORDS) words.push(word)
  }
  return words.join(', ')
}

/** The proposals that differ from what is in the form; one that was taken over stays, with a tick. */
const proposals = computed(() => {
  const made = props.suggestion
  if (made === null) return []
  const rows: { field: SeoTake; label: string; now: string; text: string }[] = [
    { field: 'title', label: 'Titel', now: props.input.seoTitle.trim(), text: made.seo_title },
    { field: 'description', label: 'Omschrijving', now: props.input.seoDescription.trim(), text: made.seo_description },
    { field: 'brand', label: 'Merk', now: props.input.brand.trim(), text: made.brand },
    { field: 'keywords', label: 'Zoekwoorden', now: props.keywords.trim(), text: made.added.length === 0 ? '' : merged(made.added) },
    { field: 'text', label: 'Producttekst', now: props.input.description.trim(), text: made.product_text },
  ]
  return rows.filter((row) => row.text !== '' && (taken.value.includes(row.field) || row.text !== row.now))
})

function take(field: SeoTake, text: string): void {
  if (!taken.value.includes(field)) taken.value.push(field)
  emit('take', field, text)
}
</script>

<template>
  <div class="seo">
    <div class="seo-part">
      <h4>SEO-suggesties</h4>
      <ul
        v-if="advice.length > 0"
        class="seo-advice"
      >
        <li
          v-for="item in advice"
          :key="item.field"
        >
          {{ item.text }}
        </li>
      </ul>
      <p v-else>
        De teksten voor zoekmachines zijn in orde.
      </p>
    </div>
    <div class="seo-part">
      <h4>Zo ziet Google het ongeveer</h4>
      <div class="seo-google">
        <small>aquatechshop.nl › product</small>
        <b>{{ preview.title }}</b>
        <span>{{ preview.description }}</span>
      </div>
    </div>
  </div>
  <UiAlert
    v-if="error"
    tone="error"
  >
    {{ error }}
  </UiAlert>
  <section
    v-if="suggestion"
    class="seo-proposals"
    aria-label="Voorstel van AI"
  >
    <h4>Voorstel van AI</h4>
    <p v-if="proposals.length === 0">
      Geen ander voorstel dan wat er nu staat.
    </p>
    <div
      v-for="row in proposals"
      :key="row.field"
      class="seo-row"
    >
      <div>
        <b>{{ row.label }}</b>
        <p class="seo-now">
          Nu: {{ row.now === '' ? 'leeg' : row.now }}
        </p>
        <p class="seo-new">
          {{ row.text }}
        </p>
        <p
          v-if="taken.includes(row.field)"
          role="status"
        >
          {{ row.field === 'text' ? 'Overgenomen in "Webshoptekst en weergave". Sla die kaart ook op.' : 'Overgenomen. Nog niet opgeslagen.' }}
        </p>
      </div>
      <UiButton
        :disabled="row.text === row.now"
        :aria-label="`${row.label} overnemen`"
        @click="take(row.field, row.text)"
      >
        Overnemen
      </UiButton>
    </div>
    <p class="seo-now">
      Controleer een voorstel voor je het overneemt. Er wordt niets vanzelf opgeslagen.
    </p>
  </section>
  <div class="seo-actions">
    <UiButton
      :busy="busy"
      @click="emit('suggest')"
    >
      Voorstel van AI
    </UiButton>
  </div>
</template>

<style scoped>
.seo {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr));
  gap: 12px 24px;
}

h4 {
  margin: 0 0 6px;
  font-size: 0.875rem;
}

p {
  margin: 0;
}

.seo-advice {
  display: grid;
  gap: 4px;
  margin: 0;
  padding-left: 18px;
}

.seo-google {
  display: grid;
  gap: 2px;
  padding: 12px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  overflow-wrap: anywhere;
}

.seo-google b {
  color: var(--at-navy);
  font-size: 1.0625rem;
  font-weight: 500;
}

.seo-proposals {
  display: grid;
  gap: 8px;
}

.seo-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: 12px;
  align-items: start;
  padding: 10px 0;
  border-top: 1px solid var(--color-line-soft);
}

.seo-now {
  color: var(--color-text-muted);
  overflow-wrap: anywhere;
}

.seo-new {
  overflow-wrap: anywhere;
  white-space: pre-line;
}

.seo-actions {
  display: flex;
  justify-content: flex-end;
}
</style>
