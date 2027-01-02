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
const DraftsTab = defineAsyncComponent(() => import('./DraftsTab.vue'))
const PlacesForm = defineAsyncComponent(() => import('./PlacesForm.vue'))
const PhotosTab = defineAsyncComponent(() => import('./PhotosTab.vue'))
const SeoTab = defineAsyncComponent(() => import('./SeoTab.vue'))
const SettingsTab = defineAsyncComponent(() => import('./SettingsTab.vue'))
const ArchiveTab = defineAsyncComponent(() => import('./ArchiveTab.vue'))
const BuilderScreen = defineAsyncComponent(() => import('./builder/BuilderScreen.vue'))

/** The tabs that are no list of content. */
const OTHER = { concepten: DraftsTab, afbeeldingen: PhotosTab, seo: SeoTab, archief: ArchiveTab, instellingen: SettingsTab }
type Tab = Part | keyof typeof OTHER
const TABS: [Tab, string][] = [['paginas', 'Pagina\'s'], ['concepten', 'Concepten'], ['diensten', 'Diensten'], ['projecten', 'Projecten'], ['stappen', 'Stappen'], ['reviews', 'Reviews'], ['afbeeldingen', 'Afbeeldingen'], ['seo', 'SEO-tips'], ['archief', 'Archief'], ['instellingen', 'Instellingen']]

const route = useRoute()
const router = useRouter()
const param = (name: string): string => (typeof route.params[name] === 'string' ? route.params[name] : '')
const part = computed(() => PARTS.find((known) => known === param('part')) ?? 'paginas')
const tab = computed<Tab>(() => TABS.find(([key]) => key === param('part'))?.[0] ?? 'paginas')
const other = computed(() => (tab.value in OTHER ? OTHER[tab.value as keyof typeof OTHER] : null))
const id = computed(() => param('id'))
const label = computed(() => TABS.find(([key]) => key === tab.value)?.[1] ?? '')
// A form names itself, so there it is not set here; back in the list this name counts again.
useRecordLabel(() => (id.value ? null : label.value))
</script>

<template>
  <BuilderScreen
    v-if="id && param('tool') === 'bouwer'"
    :id="id"
    :key="route.path"
  />
  <PlacesForm v-else-if="tab === 'concepten' && id" />
  <ContentForm
    v-else-if="id && !other"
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
      :current="tab"
      @choose="router.push(`/website/${$event}`)"
    />
    <component
      :is="other"
      v-if="other"
    />
    <ContentList
      v-else
      :key="part"
      :part="part"
      :label="label"
    />
  </template>
</template>
