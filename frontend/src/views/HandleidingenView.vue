<script setup lang="ts">
import { computed, onMounted, provide, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchGuides, type Guide } from '@/api/guides'
import { COLLAPSIBLE_CARDS } from '@/components/ui/collapsible-cards'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { isGuideFor } from '@/guide-screens'
import { can } from '@/session'

/**
 * Handleidingen (Melding: TAK-0401), test environment only: per new feature what it is, what must be on first and the
 * steps. The button in the top bar opens it with `?scherm=<path>`: then only the guides of that screen, unfolded.
 */
const route = useRoute()

const guides = ref<Guide[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)

/** The screen the user came from; empty when it has no guide, so the page then shows them all. */
const screen = computed(() => {
  const from = typeof route.query.scherm === 'string' ? route.query.scherm : ''
  return guides.value.some((guide) => isGuideFor(guide.screens, from)) ? from : ''
})
const shown = computed(() => (screen.value === '' ? guides.value : guides.value.filter((guide) => isGuideFor(guide.screens, screen.value))))

provide(COLLAPSIBLE_CARDS, { enabled: true, openAllToken: 0 })

onMounted(async () => {
  try {
    guides.value = await fetchGuides()
  } catch (error) {
    if (error instanceof ApiError && error.status === 404) loadError.value = 'Handleidingen staan alleen op de testomgeving.'
    else loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="guides">
    <UiPageHeader
      title="Handleidingen"
      subtitle="Nieuw en klaar om te testen: wat het is, wat er aan moet staan en hoe je het probeert."
    />
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <p
      v-else-if="loading"
      role="status"
    >
      Laden…
    </p>
    <UiCard v-else-if="guides.length === 0">
      <UiEmpty>Er is nu niets nieuws om te testen.</UiEmpty>
    </UiCard>
    <p v-if="screen !== ''">
      Alleen bij het scherm waar je was. <RouterLink :to="{ name: 'guides' }">
        Toon alle handleidingen
      </RouterLink>
    </p>
    <UiCard
      v-for="guide in shown"
      :key="`${guide.melding}${screen}`"
      :title="guide.title"
      :start-open="screen !== ''"
    >
      <template #actions>
        <UiPill>{{ guide.melding }}</UiPill>
      </template>
      <p>{{ guide.what }}</p>
      <template v-if="guide.modules.length + guide.rights.length + guide.settings.length > 0">
        <h3>Nodig</h3>
        <ul class="needs">
          <li
            v-for="need in guide.modules"
            :key="`module ${need.label}`"
          >
            Module {{ need.label }}
            <UiPill :tone="need.ok ? 'success' : 'danger'">
              {{ need.ok ? 'aan' : 'uit' }}
            </UiPill>
            <RouterLink
              v-if="!need.ok && can('instellingen.bewerken')"
              :to="{ name: 'modules' }"
            >
              Aanzetten
            </RouterLink>
          </li>
          <li
            v-for="need in guide.rights"
            :key="`right ${need.label}`"
          >
            Recht {{ need.label }}
            <UiPill :tone="need.ok ? 'success' : 'danger'">
              {{ need.ok ? 'heb je' : 'heb je niet' }}
            </UiPill>
          </li>
          <li
            v-for="setting in guide.settings"
            :key="setting"
          >
            {{ setting }}
          </li>
        </ul>
      </template>
      <h3>Zo test je het</h3>
      <ol>
        <li
          v-for="step in guide.steps"
          :key="step"
        >
          {{ step }}
        </li>
      </ol>
      <RouterLink
        v-if="guide.screens[0]"
        class="open"
        :to="guide.screens[0]"
      >
        Open het scherm
      </RouterLink>
    </UiCard>
  </div>
</template>

<style scoped>
.guides {
  display: grid;
  gap: 12px;
  max-width: 900px;
}

.guides > p,
.guides h3,
.guides .needs,
.guides ol {
  margin: 0;
}

.guides h3 {
  margin-top: 14px;
  font-size: 14px;
}

.guides ul,
.guides ol {
  padding-left: 20px;
  line-height: 1.7;
}

.guides ol {
  margin-bottom: 12px;
}

.open {
  display: inline-flex;
  align-items: center;
  min-height: 24px;
}
</style>
