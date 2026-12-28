<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchContent, type ContentImage, type ContentView } from '@/api/webshop-content'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { provideUnsavedGuard } from '@/composables/useUnsavedChanges'

import ImagesTab from './inhoud/ImagesTab.vue'
import MenuEditor from './inhoud/MenuEditor.vue'
import PagesTab from './inhoud/PagesTab.vue'
import PlacesTab from './inhoud/PlacesTab.vue'
import PartStatus from './inhoud/PartStatus.vue'
import SiteForm from './inhoud/SiteForm.vue'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import './inhoud/content.css'
import { can } from '@/session'
import UiTabs from '@/components/ui/UiTabs.vue'
import { choiceField, useListAddress } from '@/composables/useListAddress'

/**
 * Beheer > Webshop-inhoud (ADR 0138): the texts and pictures of the shop, as in the old screen. Every change stays a
 * draft until Publiceren; Voorbeeld bekijken shows the draft in the shop. Tabs: home page and details, menu tree, pages,
 * place pages, pictures. The start page and the pages open in the live editor (PaginaBewerkenView, ADR 0177). The site form and the menu editor stay mounted, so unsaved changes survive a switch of tab; leaving
 * the screen with unsaved changes asks first.
 */
type Tab = 'site' | 'menu' | 'pages' | 'places' | 'images'

const TABS: [Tab, string][] = [['site', 'Startpagina en gegevens'], ['menu', 'Menu'], ['pages', "Kennisbank & pagina's"], ['places', 'Plaatsen'], ['images', 'Afbeeldingen']]

const router = useRouter()
const view = ref<ContentView | null>(null)
const loadError = ref<string | null>(null)
const tab = ref<Tab>('site')
const guard = provideUnsavedGuard()
const notice = ref<{ text: string, error: boolean } | null>(null)

useListAddress({ tab: choiceField(tab, TABS.map(([value]) => ({ value }))) })

async function load(): Promise<void> {
  loadError.value = null
  try {
    view.value = await fetchContent()
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
}

onMounted(load)

function adopt(next: ContentView): void {
  view.value = next
}

function setImages(images: ContentImage[]): void {
  if (view.value) view.value = { ...view.value, images }
}

function notify(text: string, error = false): void {
  notice.value = { text, error }
}

function choose(next: Tab): void {
  notice.value = null
  tab.value = next
}
</script>

<template>
  <UiPageHeader
    title="Webshop-inhoud"
  />

  <UiAlert
    v-if="loadError"
    tone="error"
  >
    Kan de webshop-inhoud niet laden: {{ loadError }}
    <UiButton @click="load">
      Opnieuw proberen
    </UiButton>
  </UiAlert>
  <p v-else-if="view === null">
    Laden…
  </p>
  <div
    v-else
    class="sc-screen"
  >
    <p class="sc-intro">
      Pas hier de teksten en afbeeldingen van de winkel (<code>/</code>) aan. Wijzigingen blijven een concept totdat je op <b>Publiceren</b> klikt; met <b>Voorbeeld bekijken</b> zie je het concept zoals bezoekers het straks zien.
    </p>
    <UiTabs
      class="sc-tabs"
      label="Onderdelen van de webshop-inhoud"
      :tabs="TABS"
      :current="tab"
      @choose="choose"
    />
    <UiAlert
      v-if="notice"
      :tone="notice.error ? 'error' : 'success'"
    >
      {{ notice.text }}
    </UiAlert>

    <UiEditArea right="webshop.bewerken" :note="tab === 'menu'">
    <MenuEditor
      v-show="tab === 'menu'"
      :view="view"
      @adopt="adopt"
      @images="setImages"
      @notify="notify"
    />
    </UiEditArea>
    <section
      v-if="tab === 'site'"
      class="sc-block"
    >
      <h2 class="sc-title">Startpagina</h2>
      <PartStatus
        :has-draft="view.home.has_draft"
        :published-at="view.home.published_at"
        :is-default="view.home.is_default"
      />
      <p>
        Bouw de startpagina uit blokken en zie direct hoe hij eruitziet in de winkel.
      </p>
      <div v-if="can('webshop.bewerken')">
        <UiButton
          variant="primary"
          @click="router.push('/beheer/webshop/inhoud/bewerken')"
        >
          Startpagina bewerken
        </UiButton>
      </div>
    </section>
    <UiEditArea right="webshop.bewerken" :note="tab === 'site'">
    <SiteForm
      v-show="tab === 'site'"
      :view="view"
      @adopt="adopt"
      @notify="notify"
    />
    </UiEditArea>
    <PagesTab
      v-if="tab === 'pages'"
      :view="view"
      @adopt="adopt"
      @notify="notify"
    />
    <PlacesTab
      v-else-if="tab === 'places'"
      :view="view"
      @adopt="adopt"
      @notify="notify"
    />
    <ImagesTab
      v-else-if="tab === 'images'"
      :view="view"
      @images="setImages"
      @notify="notify"
    />
  </div>
  <UnsavedChangesDialog
    :labels="guard.asking.value"
    @stay="guard.stay"
    @leave="guard.leave"
  />
</template>
