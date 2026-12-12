<script setup lang="ts">
import { onMounted, reactive } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { createPortalMelding, fetchPortalSeason, MELDING_KINDS, type NewMelding } from '@/api/meldingen'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'

import './portaal.css'

/**
 * New melding in Mijn portaal (ADR 0090): what is wrong, where and when it suits. Photos come on the next screen,
 * once the melding exists. An empty address means the address on the customer card; a new address must be a real one.
 */
const route = useRoute()
const router = useRouter()
const form = reactive<NewMelding>({ kind: 'storing', urgent: false, subject: '', description: '', address: '', phone: '', email: '', preferred: '' })
const saving = useSubmit()

// From a seizoensherinnering (mail or portal, `?herinnering=<key>`): a maintenance request with its title as subject.
onMounted(async () => {
  const key = typeof route.query.herinnering === 'string' ? route.query.herinnering : null
  if (key === null) return
  form.kind = 'onderhoud'
  form.subject = 'Onderhoud aanvragen'
  try {
    const reminder = (await fetchPortalSeason()).reminders.find((item) => item.key === key)
    if (reminder !== undefined && form.subject === 'Onderhoud aanvragen') form.subject = reminder.title
  } catch {
    // Without the reminder the general subject stays; the customer can change it anyway.
  }
})

/** Sends the melding and opens it, so the customer can add photos. */
async function submit(): Promise<void> {
  let id = ''
  const done = await saving.run(async () => {
    id = (await createPortalMelding({ ...form })).id
  })
  if (done) await router.push({ name: 'portal-melding', params: { id }, query: { nieuw: '1' } })
}
</script>

<template>
  <p class="pt-back">
    <RouterLink :to="{ name: 'portal' }">
      Terug naar Mijn portaal
    </RouterLink>
  </p>

  <UiPageHeader
    title="Nieuwe melding"
    subtitle="Meld een storing, vraag onderhoud aan of stel een vraag. Foto's voegt u na het versturen toe."
  />

  <UiCard>
    <form
      class="pt-stack"
      @submit.prevent="submit"
    >
      <UiAlert
        v-if="saving.error.value"
        tone="error"
      >
        {{ saving.error.value }}
      </UiAlert>
      <UiFormGrid>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Soort"
          :error="saving.fieldError('kind')"
          required
        >
          <UiSelect
            :id="id"
            v-model="form.kind"
            :options="MELDING_KINDS"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Onderwerp"
          hint="In een paar woorden, bijvoorbeeld: sproeier lekt bij het terras."
          :error="saving.fieldError('subject')"
          required
        >
          <UiInput
            :id="id"
            v-model="form.subject"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Omschrijving"
          hint="Wat ziet u, sinds wanneer, en waar in de tuin?"
          :error="saving.fieldError('description')"
          required
        >
          <UiTextarea
            :id="id"
            v-model="form.description"
            :described-by="describedBy"
            :invalid="invalid"
            :maxlength="4000"
          />
        </UiField>
        <label class="pt-check full">
          <input
            v-model="form.urgent"
            type="checkbox"
          >
          <span>Spoed: er is schade of de beregening staat niet meer uit</span>
        </label>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Adres (als het een ander adres is)"
          hint="Leeg laten = het adres dat bij ons bekend is."
          :error="saving.fieldError('address')"
        >
          <UiInput
            :id="id"
            v-model="form.address"
            autocomplete="street-address"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Telefoon"
          :error="saving.fieldError('phone')"
        >
          <UiInput
            :id="id"
            v-model="form.phone"
            type="tel"
            autocomplete="tel"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="E-mail"
          :error="saving.fieldError('email')"
        >
          <UiInput
            :id="id"
            v-model="form.email"
            type="email"
            autocomplete="email"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Wanneer komt het u uit?"
          hint="Bijvoorbeeld: liefst op dinsdag of donderdag in de ochtend."
          :error="saving.fieldError('preferred')"
        >
          <UiInput
            :id="id"
            v-model="form.preferred"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </UiFormGrid>
      <div class="pt-actions">
        <UiButton
          type="submit"
          variant="primary"
          :busy="saving.busy.value"
        >
          Melding versturen
        </UiButton>
      </div>
    </form>
  </UiCard>
</template>
