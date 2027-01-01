<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { chooseSitemap, fetchSeo, type SeoReport, type SitemapChoice } from '@/api/website-seo'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'

import { LEVELS } from './seo'
import SeoTip from './SeoTip.vue'

/** The SEO tips of the whole website, by what is wrong; the server puts the most important first. */
const report = ref<SeoReport | null>(null)
const loadError = ref<string | null>(null)
const { busy, error, run } = useSubmit()
const done = ref('')

async function load(): Promise<void> {
  loadError.value = null
  try {
    report.value = await fetchSeo()
  } catch (problem) {
    loadError.value = problem instanceof ApiError ? problem.userMessage : 'Onbekende fout'
  }
}

const DONE: Record<SitemapChoice, (label: string) => string> = {
  show: (label) => `"${label}" staat nu op de sitemap.`,
  ignore: (label) => `De tip over "${label}" is weg. De pagina zelf is niet veranderd.`,
  undo: (label) => `De keuze voor "${label}" is ongedaan gemaakt.`,
}

/** What to do with a page that no link leads to. */
async function choose(page: { id: string, label: string }, choice: SitemapChoice): Promise<void> {
  done.value = ''
  await run(async () => {
    await chooseSitemap(page.id, choice)
    await load()
    done.value = DONE[choice](page.label)
  })
}

onMounted(load)
</script>

<template>
  <UiAlert
    v-if="loadError ?? error"
    tone="error"
  >
    {{ loadError ?? error }}
    <UiButton
      v-if="loadError"
      @click="load"
    >
      Opnieuw proberen
    </UiButton>
  </UiAlert>
  <UiAlert
    v-else-if="done"
    tone="success"
  >
    {{ done }}
  </UiAlert>
  <p
    v-if="report === null && loadError === null"
    aria-busy="true"
  >
    Laden…
  </p>
  <div
    v-else-if="report"
    class="seo"
  >
    <p>
      {{ report.total }} pagina's gemeten, {{ report.without_tips }} zonder tips. Het belangrijkste staat bovenaan.
      De sitemap heeft {{ report.sitemap }} adressen en volgt elke wijziging vanzelf.
    </p>
    <UiAlert
      v-if="report.groups.length === 0"
      tone="success"
    >
      Alle controles zijn in orde.
    </UiAlert>
    <template v-else>
      <p class="seo-hint">
        De tips komen uit de inhoud die nu op de website staat en verdwijnen zodra je die verbetert. Ze volgen de uitleg van Google zelf. Een plek in Google kan niemand beloven.
      </p>
      <ul class="seo-hint seo-levels">
        <li
          v-for="(level, name) in LEVELS"
          :key="name"
        >
          <strong>{{ level.label }}:</strong> {{ level.hint }}
        </li>
      </ul>
      <UiCard
        v-for="group in report.groups"
        :key="group.check"
      >
        <SeoTip :check="group">
          <details :open="group.pages.length <= 5">
            <summary>{{ group.pages.length }} {{ group.pages.length === 1 ? 'pagina' : 'pagina\'s' }}</summary>
            <ul class="seo-pages">
              <li
                v-for="page in group.pages"
                :key="`${page.kind} ${page.id}`"
              >
                <RouterLink :to="`/website/${page.kind}/${page.id}`">
                  {{ page.label }}
                </RouterLink>
                <div class="seo-details">
                  <span
                    v-for="tip in page.tips"
                    :key="tip.place + tip.detail"
                  ><template v-if="tip.place">{{ tip.place }}: </template>{{ tip.detail }}</span>
                  <div
                    v-if="page.can_show !== null && can('website.bewerken')"
                    class="seo-choices"
                  >
                    <UiButton
                      v-if="page.can_show"
                      variant="primary"
                      :disabled="busy"
                      :aria-label="`Op de sitemap: ${page.label}`"
                      @click="choose(page, 'show')"
                    >
                      Op de sitemap
                    </UiButton>
                    <UiButton
                      :disabled="busy"
                      :aria-label="`Negeren: ${page.label}`"
                      @click="choose(page, 'ignore')"
                    >
                      Negeren
                    </UiButton>
                  </div>
                </div>
              </li>
            </ul>
          </details>
        </SeoTip>
      </UiCard>
    </template>
    <UiCard
      v-if="report.chosen.length > 0"
      title="Keuzes voor de sitemap"
    >
      <ul class="seo-pages">
        <li
          v-for="page in report.chosen"
          :key="page.id"
        >
          <span>{{ page.label }}</span>
          <div class="seo-choices">
            {{ page.shown ? 'Op de sitemap' : 'Genegeerd' }}
            <UiButton
              v-if="can('website.bewerken')"
              :disabled="busy"
              :aria-label="`Ongedaan maken: ${page.label}`"
              @click="choose(page, 'undo')"
            >
              Ongedaan maken
            </UiButton>
          </div>
        </li>
      </ul>
    </UiCard>
  </div>
</template>

<style scoped>
.seo {
  display: grid;
  min-width: 0;
  margin-top: 16px;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.seo > p {
  margin: 0;
}

.seo-hint {
  color: var(--color-text-muted);
}

.seo-levels {
  display: flex;
  flex-wrap: wrap;
  margin: 0;
  padding: 0;
  gap: 4px 20px;
  list-style: none;
}

summary {
  min-height: 32px;
  line-height: 32px;
  cursor: pointer;
}

.seo-pages {
  margin: 0;
  padding: 0;
  list-style: none;
}

.seo-pages li {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 2fr);
  gap: 2px 16px;
  padding: 7px 0;
  border-top: 1px solid var(--color-border);
  overflow-wrap: anywhere;
}

.seo-pages a {
  min-height: 24px;
}

.seo-details {
  display: grid;
  gap: 4px;
}

.seo-choices {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

@media (width <= 700px) {
  .seo-pages li {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
