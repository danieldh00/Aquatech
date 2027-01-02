<script setup lang="ts">
import { computed, ref } from 'vue'

import { suggestForSearches, suggestSeo, type SeoSuggestion } from '@/api/website-seo'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'

import { textHtml } from './seo'

/** Asks AI for a proposal, only on a click. The user reads it and puts it in the form. */
const props = defineProps<{
  kind: string
  id: string
  ready: boolean
  /** For the searches of the page: the one to improve it for ('' for all of them) and the fields that can take a new piece of text. */
  searches?: { search: string, fields: readonly { name: string, label: string }[] }
}>()
const emit = defineEmits<{ fill: [field: string, text: string], add: [field: string, html: string] }>()

const suggestion = ref<SeoSuggestion | null>(null)
const filled = ref<string[]>([])
const target = ref(props.searches?.fields[props.searches.fields.length - 1]?.name ?? '')
const added = ref('')
const { busy, error, run } = useSubmit()

const texts = computed(() => [
  { field: 'meta_title', label: 'Meta titel', text: suggestion.value?.title ?? '' },
  { field: 'meta_description', label: 'Meta omschrijving', text: suggestion.value?.description ?? '' },
].filter(({ text }) => text !== ''))

async function write(): Promise<void> {
  await run(async () => {
    const again = suggestion.value !== null
    suggestion.value = await (props.searches ? suggestForSearches(props.kind, props.id, props.searches.search, again) : suggestSeo(props.kind, props.id, again))
    filled.value = []
    added.value = ''
  })
}

function fill(field: string, text: string): void {
  emit('fill', field, text)
  filled.value.push(field)
}

/** Once per proposal: a second click would put the same text there twice. */
function add(): void {
  if (suggestion.value === null) return
  emit('add', target.value, textHtml(suggestion.value.heading, suggestion.value.paragraphs))
  added.value = props.searches?.fields.find(({ name }) => name === target.value)?.label ?? ''
}
</script>

<template>
  <section class="suggest">
    <h3>{{ searches ? 'Voorstel van AI voor deze zoekopdrachten' : 'Voorstel van AI' }}</h3>
    <p v-if="!ready">
      AI kan hier een voorstel schrijven, maar staat uit of heeft nog geen API-sleutel (Beheer &gt; Koppelingen &gt; AI-sleutel).
    </p>
    <template v-else>
      <p class="suggest-hint">
        {{ searches ? 'Stuurt de belangrijkste zoekopdrachten, de opgeslagen tekst van deze pagina en die van je diensten naar Anthropic.' : 'Stuurt de opgeslagen tekst van deze pagina, en de foto\'s zonder alt-tekst, naar Anthropic.' }} Controleer een voorstel altijd: AI kan fouten maken.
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
        <template v-if="suggestion.paragraphs.length > 0">
          <dt>Nieuw stuk tekst</dt>
          <dd>
            <div class="suggest-text">
              <h4 v-if="suggestion.heading">
                {{ suggestion.heading }}
              </h4>
              <p
                v-for="paragraph in suggestion.paragraphs"
                :key="paragraph"
              >
                {{ paragraph }}
              </p>
            </div>
            <p
              v-if="!searches?.fields.length"
              class="suggest-hint"
            >
              Deze pagina komt uit de paginabouwer: kopieer de tekst en zet hem daar in een blok.
            </p>
            <span
              v-else-if="added"
              role="status"
            >Toegevoegd onder {{ added }}, nog niet opgeslagen.</span>
            <template v-else>
              <UiSelect
                id="seo-voorstel-veld"
                v-model="target"
                aria-label="Toevoegen aan"
                :options="searches.fields.map(({ name, label }) => ({ value: name, label }))"
              />
              <UiButton @click="add">
                Onderaan toevoegen
              </UiButton>
            </template>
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
        Een deel is weggelaten: er stond een getal of adres in dat niet op de {{ searches ? 'website' : 'pagina' }} staat.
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
h4,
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

.suggest-text {
  display: grid;
  gap: 8px;
  flex-basis: 100%;
}

.suggest-text + :deep(select) {
  width: auto;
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
