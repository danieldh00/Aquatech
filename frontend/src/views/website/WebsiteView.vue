<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { PARTS, type Part } from '@/api/website'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiTabs from '@/components/ui/UiTabs.vue'
import { useRecordLabel } from '@/composables/useSubmit'

import ContentList from './ContentList.vue'

/**
 * Aquatechservice > Website (Melding: TAK-0635, ADR 0196): the content of the website. One screen with the address
 * /website/<part>/<id>: a list, the form of one item, or the page builder for a page.
 */
const ContentForm = defineAsyncComponent(() => import('./ContentForm.vue'))
const BuilderScreen = defineAsyncComponent(() => import('./builder/BuilderScreen.vue'))

const TABS: [Part, string][] = [['paginas', 'Pagina\'s'], ['diensten', 'Diensten'], ['projecten', 'Projecten'], ['stappen', 'Stappen'], ['reviews', 'Reviews']]

const route = useRoute()
const router = useRouter()
const param = (name: string): string => (typeof route.params[name] === 'string' ? route.params[name] : '')
const part = computed(() => PARTS.find((known) => known === param('part')) ?? 'paginas')
const id = computed(() => param('id'))
const label = computed(() => TABS.find(([key]) => key === part.value)?.[1] ?? '')
useRecordLabel(() => label.value)
</script>

<template>
  <BuilderScreen
    v-if="id && param('tool') === 'bouwer'"
    :id="id"
    :key="route.path"
  />
  <ContentForm
    v-else-if="id"
    :id="id === 'nieuw' ? null : id"
    :key="route.path"
    :part="part"
    :label="label"
  />
  <template v-else>
    <UiPageHeader
      title="Website"
      subtitle="De teksten en foto's van aquatechservice.nl. Wat je hier opslaat, zien bezoekers meteen."
    />
    <UiTabs
      label="Onderdelen van de website"
      :tabs="TABS"
      :current="part"
      @choose="router.push(`/website/${$event}`)"
    />
    <ContentList
      :key="part"
      :part="part"
      :label="label"
    />
  </template>
</template>
