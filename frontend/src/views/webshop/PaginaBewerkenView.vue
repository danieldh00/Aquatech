<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchContent, type ContentView } from '@/api/webshop-content'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { provideUnsavedGuard } from '@/composables/useUnsavedChanges'

import './inhoud/content.css'
import './inhoud/live/editor.css'
import { TEMPLATE_SLUG } from './inhoud/content-model'
import LiveEditor from './inhoud/live/LiveEditor.vue'

/**
 * Beheer > Webshop-inhoud > a page in the live editor (ADR 0177), over the whole window. Without a name in the address it is
 * the start page. The menu and the header stay below it and are switched off as long as the editor is open.
 */
const route = useRoute()
const slug = computed(() => (typeof route.params.slug === 'string' && route.params.slug !== '' ? route.params.slug : null))

const view = ref<ContentView | null>(null)
const loadError = ref<string | null>(null)
const guard = provideUnsavedGuard()
const known = computed(() => view.value !== null && (slug.value === null || slug.value === 'over-ons' || slug.value === TEMPLATE_SLUG
  || view.value.defaults.legal[slug.value] !== undefined || view.value.pages.some((page) => page.slug === slug.value)))

async function load(): Promise<void> {
  loadError.value = null
  try {
    view.value = await fetchContent()
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
}

const setInert = (inert: boolean): void => { document.getElementById('app')?.toggleAttribute('inert', inert) }

onMounted(() => {
  setInert(true)
  void load()
})
onBeforeUnmount(() => { setInert(false) })
</script>

<template>
  <Teleport to="body">
    <main class="live-screen">
      <LiveEditor
        v-if="view && known"
        :key="slug ?? ''"
        :view="view"
        :slug="slug"
        @adopt="view = $event"
      />
      <div
        v-else
        class="live-start"
      >
        <h1>Pagina bewerken</h1>
        <UiAlert
          v-if="loadError"
          tone="error"
        >
          Kan de webshop-inhoud niet laden: {{ loadError }}
        </UiAlert>
        <p v-else-if="view">
          Deze pagina bestaat niet (meer).
        </p>
        <p v-else>
          Laden…
        </p>
        <UiButton
          v-if="loadError"
          @click="load"
        >
          Opnieuw proberen
        </UiButton>
        <RouterLink to="/beheer/webshop/inhoud">
          Terug naar Webshop-inhoud
        </RouterLink>
      </div>
      <UnsavedChangesDialog
        :labels="guard.asking.value"
        @stay="guard.stay"
        @leave="guard.leave"
      />
    </main>
  </Teleport>
</template>
