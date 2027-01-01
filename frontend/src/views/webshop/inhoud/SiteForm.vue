<script setup lang="ts">
import { ref, watch } from 'vue'

import { saveSite, type ContentView } from '@/api/webshop-content'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

import CheckField from '@/page-builder/CheckField.vue'
import { workingSite } from './content-model'
import PartActions from './PartActions.vue'
import PartStatus from './PartStatus.vue'
import TextField from '@/page-builder/TextField.vue'
import { usePartActions } from './use-part-actions'

/**
 * Part "Gegevens van de winkel": what every page of the shop shows around its content (notice bar, contact details, text in the
 * footer). The start page itself is built in the live page editor (ADR 0177).
 */
const props = defineProps<{ view: ContentView }>()

const emit = defineEmits<{
  adopt: [view: ContentView]
  notify: [message: string]
}>()

const site = ref(workingSite(props.view))
const { markClean } = useDirtyBlock('Gegevens van de winkel', () => site.value)
markClean()

function load(): void {
  site.value = workingSite(props.view)
  markClean()
}

/** Only a changed site on the server replaces the form; saving another part or a new picture keeps the edits. */
watch(() => JSON.stringify(props.view.site), load)

// The form is inert during a request: what is typed then would be lost or count as saved.
const actions = usePartActions({
  part: () => 'site',
  save: () => saveSite(JSON.parse(JSON.stringify(site.value)) as Record<string, unknown>),
  previewPath: () => '',
  adopt: (view) => { emit('adopt', view) },
  notify: (message) => { emit('notify', message) },
  settled: load,
})
</script>

<template>
  <form
    class="sc-form"
    :inert="actions.busy.value"
    autocomplete="off"
    @submit.prevent
  >
    <PartStatus
      :has-draft="view.site.has_draft"
      :published-at="view.site.published_at"
      :is-default="view.site.is_default"
    />

    <fieldset class="sc-block">
      <legend>Mededelingenbalk</legend>
      <CheckField
        v-model="site.notice.enabled"
        label="Toon de balk bovenaan de shop"
      />
      <TextField
        v-model="site.notice.text"
        label="Tekst"
        long
        :max="300"
      />
      <label class="sc-field">
        Achtergrondkleur
        <select v-model="site.notice.color">
          <option
            v-for="(name, key) in view.notice_colors"
            :key="key"
            :value="key"
          >{{ name }}</option>
        </select>
      </label>
    </fieldset>

    <fieldset class="sc-block">
      <legend>Contactgegevens en voet</legend>
      <div class="sc-pair">
        <TextField
          v-model="site.contact.phone"
          label="Telefoon"
          :max="30"
        />
        <TextField
          v-model="site.contact.email"
          label="E-mail"
          :max="120"
        />
        <TextField
          v-model="site.contact.kvk"
          label="K.v.k.-nummer"
          :max="20"
        />
      </div>
      <TextField
        v-model="site.contact.address"
        label="Adres"
        :max="120"
      />
      <TextField
        v-model="site.footer.about"
        label="Korte tekst bij &quot;Over ons&quot; in de voet"
        long
        :max="300"
      />
    </fieldset>

    <PartActions
      :has-draft="view.site.has_draft"
      :can-revert="view.site.can_revert"
      :busy="actions.busy.value"
      :error="actions.error.value"
      @act="actions.act"
    />
  </form>
</template>
