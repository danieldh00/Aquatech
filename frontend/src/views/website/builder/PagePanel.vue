<script setup lang="ts">
import type { LayoutState } from '@/api/website-builder'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'

/** Panel "Pagina": where the page is, whether visitors see it, and its versions. */
const props = defineProps<{ address: string, site: string | null, formPath: string, isDraft: boolean, state: LayoutState, mayPublish: boolean }>()
const emit = defineEmits<{ act: [action: 'discard' | 'revert' | 'off'] }>()

const moment = (at: string | null): string => (at === null ? '' : new Date(at).toLocaleString('nl-NL', { dateStyle: 'long', timeStyle: 'short', timeZone: 'Europe/Amsterdam' }))
</script>

<template>
  <div class="live-pane">
    <h2>Pagina</h2>
    <UiAlert
      v-if="props.isDraft"
      tone="warning"
    >
      Deze pagina is nog een concept. Bezoekers zien hem nog niet.
    </UiAlert>
    <UiAlert
      v-else-if="props.state.live"
      tone="success"
    >
      Bezoekers zien deze pagina uit de paginabouwer. Gepubliceerd op {{ moment(props.state.published_at) }}.
      {{ props.state.has_draft ? 'Er zijn wijzigingen die nog niet live staan.' : '' }}
    </UiAlert>
    <UiAlert v-else>
      Bezoekers zien nog de gewone pagina. Dat verandert pas als je op Publiceren drukt.
    </UiAlert>
    <p class="live-note">
      <template v-if="props.isDraft || props.site === null">
        Adres: {{ props.address }}
      </template>
      <template v-else>
        Adres: <a
          :href="props.site + props.address"
          target="_blank"
          rel="noopener"
        >{{ props.address }}</a>
      </template>
    </p>

    <h3>Zoekmachines en titel</h3>
    <p class="live-note">
      De titel in de voet en op de sitemap en de teksten voor Google vul je in bij
      <RouterLink :to="props.formPath">de gewone bewerker</RouterLink>.
    </p>

    <h3>Versies</h3>
    <UiButton
      v-if="props.state.can_revert && props.mayPublish"
      @click="emit('act', 'revert')"
    >
      Vorige versie terugzetten
    </UiButton>
    <UiButton
      v-if="props.state.has_draft"
      variant="danger"
      @click="emit('act', 'discard')"
    >
      Concept weggooien
    </UiButton>
    <UiButton
      v-if="props.state.live && props.mayPublish"
      @click="emit('act', 'off')"
    >
      Terug naar de gewone pagina
    </UiButton>
    <p
      v-if="!props.state.can_revert && !props.state.has_draft && !props.state.live"
      class="live-note"
    >
      Er is nog niets opgeslagen.
    </p>
  </div>
</template>
