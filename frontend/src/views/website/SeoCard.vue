<script setup lang="ts">
import { computed } from 'vue'

import type { ContentForm } from '@/api/website'
import UiCard from '@/components/ui/UiCard.vue'
import { can } from '@/session'

import { byCheck } from './seo'
import SeoSuggest from './SeoSuggest.vue'
import SeoTip from './SeoTip.vue'

/** The SEO tips for the item of a form. They are about what is saved, so they follow after every save. */
const { seo } = defineProps<{ kind: string, id: string, seo: NonNullable<ContentForm['seo']> }>()
const emit = defineEmits<{ fill: [field: string, text: string] }>()
const groups = computed(() => byCheck(seo.tips))
</script>

<template>
  <UiCard :title="`SEO-tips (${seo.tips.length})`">
    <p v-if="seo.tips.length === 0">
      Geen tips: alle controles zijn in orde.
    </p>
    <p
      v-else
      class="seo-measured"
    >
      Gemeten in wat is opgeslagen. Na opslaan wordt opnieuw gemeten.
    </p>
    <SeoTip
      v-for="group in groups"
      :key="group[0].check"
      :check="group[0]"
    >
      <ul>
        <li
          v-for="tip in group"
          :key="tip.place + tip.detail"
        >
          <strong v-if="tip.place">{{ tip.place }}: </strong>{{ tip.detail }}
        </li>
      </ul>
    </SeoTip>
    <SeoSuggest
      v-if="seo.ai !== null && can('website.bewerken')"
      :id="id"
      :kind="kind"
      :ready="seo.ai"
      @fill="(field, text) => emit('fill', field, text)"
    />
  </UiCard>
</template>

<style scoped>
.seo-measured {
  color: var(--color-text-muted);
}

ul {
  margin: 0;
  padding-left: 18px;
}
</style>
