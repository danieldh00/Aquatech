<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchSitePage, type SitePageBuilder } from '@/api/website-builder'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { provideUnsavedGuard } from '@/composables/useUnsavedChanges'

import '@/views/webshop/inhoud/content.css'
import SiteEditor from './SiteEditor.vue'

/** A page of the website in the page builder, over the whole window. The menu and the header stay below it, switched off. */
const props = defineProps<{ id: string }>()

const page = ref<SitePageBuilder | null>(null)
const error = ref<string | null>(null)
const guard = provideUnsavedGuard()

async function load(): Promise<void> {
  error.value = null
  try {
    page.value = await fetchSitePage(props.id)
  } catch (problem) {
    error.value = problem instanceof ApiError ? problem.userMessage : 'Onbekende fout'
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
      <SiteEditor
        v-if="page"
        :page="page"
      />
      <div
        v-else
        class="live-start"
      >
        <h1>Pagina bewerken</h1>
        <UiAlert
          v-if="error"
          tone="error"
        >
          Kan de pagina niet laden: {{ error }}
        </UiAlert>
        <p v-else>
          Laden…
        </p>
        <UiButton
          v-if="error"
          @click="load"
        >
          Opnieuw proberen
        </UiButton>
        <RouterLink to="/website/paginas">
          Terug naar Website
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
