<script setup lang="ts">
import { computed, ref } from 'vue'

import { suggestSeo, type SeoSuggestion } from '@/api/website-seo'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import { useSubmit } from '@/composables/useSubmit'

/** Asks AI for a proposal, only on a click. The user reads it and puts it in the form. */
const props = defineProps<{ kind: string, id: string, ready: boolean }>()
const emit = defineEmits<{ fill: [field: string, text: string] }>()

const suggestion = ref<SeoSuggestion | null>(null)
const filled = ref<string[]>([])
const { busy, error, run } = useSubmit()

const texts = computed(() => [
  { field: 'meta_title', label: 'Meta titel', text: suggestion.value?.title ?? '' },
  { field: 'meta_description', label: 'Meta omschrijving', text: suggestion.value?.description ?? '' },
].filter(({ text }) => text !== ''))

async function write(): Promise<void> {
  await run(async () => {
    suggestion.value = await suggestSeo(props.kind, props.id, suggestion.value !== null)
    filled.value = []
  })
}

function fill(field: string, text: string): void {
  emit('fill', field, text)
  filled.value.push(field)
}
</script>

<template>
  <section class="suggest">
    <h3>Voorstel van AI</h3>
    <p v-if="!ready">
      AI kan hier een voorstel schrijven, maar staat uit of heeft nog geen API-sleutel (Beheer &gt; Koppelingen &gt; AI-sleutel).
    </p>
    <template v-else>
      <p class="suggest-hint">
        Stuurt de opgeslagen tekst van deze pagina, en de foto's zonder alt-tekst, naar Anthropic. Controleer een voorstel altijd: AI kan fouten maken.
      </p>
      <dl v-if="suggestion">
        <template
          v-for="{ field, label, text } in texts"
          :key="field"
        >
          <dt>{{ label }} ({{ text.length }} tekens)</dt>
          <dd>
            <p>{{ text }}</p>
            <UiButton
              :aria-label="`Invullen: ${label}`"
              @click="fill(field, text)"
            >
              Invullen
            </UiButton>
            <span
              v-if="filled.includes(field)"
              role="status"
            >Ingevuld bij Zoekmachines, nog niet opgeslagen.</span>
          </dd>
        </template>
        <template
          v-for="alt in suggestion.alts"
          :key="alt.place + String(alt.number)"
        >
          <dt>Alt-tekst voor {{ alt.place }}, afbeelding {{ alt.number }}</dt>
          <dd>
            <p class="suggest-copy">
              {{ alt.text }}
            </p>
            <p class="suggest-hint">
              Kopieer hem en zet hem bij <RouterLink to="/website/afbeeldingen?toon=zonder-alt">
                Afbeeldingen
              </RouterLink> bij deze foto.
            </p>
          </dd>
        </template>
        <template v-if="suggestion.questions.length > 0">
          <dt>Beantwoord dit in de tekst, dan wordt hij echt van deze pagina</dt>
          <dd>
            <ul>
              <li
                v-for="question in suggestion.questions"
                :key="question"
              >
                {{ question }}
              </li>
            </ul>
          </dd>
        </template>
      </dl>
      <UiAlert
        v-if="suggestion?.dropped"
        tone="warning"
      >
        Een deel is weggelaten: er stond een getal of adres in dat niet op de pagina staat.
      </UiAlert>
      <UiAlert
        v-if="error"
        tone="error"
      >
        {{ error }}
      </UiAlert>
      <div>
        <UiButton
          :busy="busy"
          @click="write"
        >
          {{ suggestion ? 'Ander voorstel' : 'Voorstel laten schrijven' }}
        </UiButton>
      </div>
    </template>
  </section>
</template>

<style scoped>
.suggest {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 10px;
  padding-top: 14px;
  border-top: 1px solid var(--color-border);
}

h3,
p,
dl,
dd,
ul {
  margin: 0;
}

h3 {
  font-size: 0.9375rem;
}

dl {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 6px;
}

dt {
  font-weight: 600;
}

dd {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  margin-bottom: 8px;
  gap: 6px 10px;
  overflow-wrap: anywhere;
}

dd > p {
  flex-basis: 100%;
}

ul {
  padding-left: 18px;
}

.suggest-hint {
  color: var(--color-text-muted);
}

.suggest-copy {
  user-select: all;
}
</style>
