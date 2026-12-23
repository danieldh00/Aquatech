<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'

import { lookupAddress } from '@/api/klanten'
import { ApiError } from '@/api/errors'
import { addPortalMeldingPhoto, createPortalMelding, fetchPortalSeason, type NewMelding } from '@/api/meldingen'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import { useSubmit } from '@/composables/useSubmit'
import { resizedImage } from '@/utils/resize-image'

import PortalModal from './PortalModal.vue'

/**
 * "Storing of onderhoud melden" as a window over Mijn portaal, like the old portal: kind, urgent, the installation it
 * is about, subject, description, address (postcode + house number fill it from the BAG), phone, the preferred moment
 * and up to 6 photos that go up after the melding exists (ADR 0100).
 */
const props = defineProps<{
  installations: { id: string; title: string; address: string }[]
  address: string
  phone: string
  seasonKey: string | null
}>()
const emit = defineEmits<{ close: []; created: [number: string] }>()

const MAX_PHOTOS = 6
const form = reactive<NewMelding>({
  kind: 'storing', urgent: false, subject: '', description: '', address: props.address, phone: props.phone, email: '', preferred: '',
  installation_id: props.installations.length === 1 ? (props.installations[0]?.id ?? null) : null,
})
const postcode = ref('')
const houseNumber = ref('')
const suffix = ref('')
const addressNote = ref<string | null>(null)
const files = ref<File[]>([])
const problem = ref<string | null>(null)
/** The melding once the server made it, with the number of photos already sent (TAK-0122). */
const sent = ref<{ id: string; number: string; photos: number } | null>(null)
const { busy, error, run, fieldError } = useSubmit()

const previews = computed(() => files.value.map((file) => URL.createObjectURL(file)))
const showUrgent = computed(() => form.kind !== 'overig')

onMounted(async () => {
  if (props.seasonKey === null) return
  form.kind = 'onderhoud'
  form.subject = 'Onderhoud aanvragen'
  try {
    const reminder = (await fetchPortalSeason()).reminders.find((item) => item.key === props.seasonKey)
    if (reminder !== undefined && form.subject === 'Onderhoud aanvragen') form.subject = reminder.title
  } catch {
    // Without the reminder the general subject stays; the customer can change it anyway.
  }
})

const typedAddress = computed(() => [postcode.value, houseNumber.value, suffix.value].some((part) => part.trim() !== ''))
let lookupTimer: ReturnType<typeof setTimeout> | undefined
let asked = 0

/**
 * Looks the address up shortly after a complete postcode and a house number. The address of an earlier answer goes as
 * soon as the fields change, so the melding never leaves with the wrong address; empty fields bring back the own address.
 */
watch([postcode, houseNumber, suffix], () => {
  clearTimeout(lookupTimer)
  asked++
  addressNote.value = null
  form.address = typedAddress.value ? '' : props.address
  if (!/^\d{4}\s?[A-Za-z]{2}$/.test(postcode.value.trim()) || houseNumber.value.trim() === '') return
  lookupTimer = setTimeout(() => void findAddress(), 500)
})
onBeforeUnmount(() => {
  clearTimeout(lookupTimer)
})

async function findAddress(): Promise<void> {
  const current = asked
  try {
    const result = await lookupAddress(postcode.value.replace(/\s/g, ''), houseNumber.value, suffix.value)
    if (current !== asked) return
    if (result.found && result.text !== undefined) {
      form.address = result.text
      addressNote.value = null
    } else {
      addressNote.value = result.message ?? 'Dit adres staat niet in het BAG.'
    }
  } catch (caught) {
    if (current === asked) addressNote.value = caught instanceof ApiError ? caught.userMessage : 'Opzoeken mislukt.'
  }
}

/** Takes the chosen photos (at most 6) for the preview. */
function choose(event: Event): void {
  const chosen = Array.from((event.target as HTMLInputElement).files ?? [])
  files.value = chosen.slice(0, MAX_PHOTOS)
  if (chosen.length > MAX_PHOTOS) problem.value = `Maximaal ${String(MAX_PHOTOS)} foto's; de eerste ${String(MAX_PHOTOS)} worden meegestuurd.`
}

/** Checks the input, sends the melding and then the photos one by one. */
async function submit(): Promise<void> {
  problem.value = null
  if (form.subject.trim() === '') {
    problem.value = 'Geef een kort onderwerp.'
    return
  }
  if (form.description.trim().length < 10) {
    problem.value = 'Beschrijf wat er aan de hand is.'
    return
  }
  if (typedAddress.value && form.address === '') {
    problem.value = 'Het adres is nog niet gevonden. Controleer postcode en huisnummer, of maak die velden leeg.'
    return
  }
  const done = await run(async () => {
    // A retry after an error goes on with the melding already made and the photos not sent yet: never a second melding.
    sent.value ??= { ...(await createPortalMelding({ ...form, installation_id: form.installation_id || null })), photos: 0 }
    const melding = sent.value
    for (const file of files.value.slice(melding.photos)) {
      const [image, thumb] = await Promise.all([resizedImage(file, 2048), resizedImage(file, 400)])
      await addPortalMeldingPhoto(melding.id, { image, thumb })
      melding.photos++
    }
  })
  if (done && sent.value !== null) emit('created', sent.value.number)
}
</script>

<template>
  <PortalModal
    label="Storing of onderhoud melden"
    @close="emit('close')"
  >
    <h2>Storing of onderhoud melden</h2>
    <form
      class="pt-form"
      novalidate
      @submit.prevent="submit"
    >
      <fieldset class="pt-kinds">
        <legend>Waar gaat het om?</legend>
        <label class="pt-chk"><input
          v-model="form.kind"
          type="radio"
          value="storing"
        > Storing</label>
        <label class="pt-chk"><input
          v-model="form.kind"
          type="radio"
          value="onderhoud"
        > Onderhoud</label>
        <label class="pt-chk"><input
          v-model="form.kind"
          type="radio"
          value="overig"
        > Vraag of verzoek</label>
      </fieldset>
      <label
        v-if="showUrgent"
        class="pt-chk"
      ><input
        v-model="form.urgent"
        type="checkbox"
      > Spoed (bijvoorbeeld een lekkage die niet stopt)</label>
      <label v-if="installations.length > 0">Installatie
        <select v-model="form.installation_id">
          <option :value="null">Weet ik niet / niet van toepassing</option>
          <option
            v-for="item in installations"
            :key="item.id"
            :value="item.id"
          >{{ item.title }}<template v-if="item.address"> ({{ item.address }})</template></option>
        </select>
      </label>
      <label>Onderwerp
        <input
          v-model="form.subject"
          maxlength="200"
          placeholder="Bijv. sproeiers bij de border gaan niet aan"
        >
      </label>
      <p
        v-if="fieldError('subject')"
        class="pt-error"
      >{{ fieldError('subject') }}</p>
      <label>Omschrijving
        <textarea
          v-model="form.description"
          rows="4"
          maxlength="4000"
          placeholder="Wat ziet u, sinds wanneer, en welke zone of welk deel van de tuin?"
        />
      </label>
      <p
        v-if="fieldError('description')"
        class="pt-error"
      >{{ fieldError('description') }}</p>
      <div class="pt-row3">
        <label>Postcode<input
          v-model="postcode"
          autocomplete="off"
          placeholder="1234 AB"
        ></label>
        <label>Huisnr.<input
          v-model="houseNumber"
          inputmode="numeric"
          autocomplete="off"
          placeholder="12"
        ></label>
        <label>Toev.<input
          v-model="suffix"
          autocomplete="off"
          placeholder="A"
        ></label>
      </div>
      <p class="pt-muted-small">
        {{ addressNote ?? 'Vul postcode en huisnummer in, het adres volgt vanzelf.' }}
      </p>
      <div class="pt-row2">
        <label>Adres
          <input
            :value="form.address.replace(/\n/g, ', ')"
            maxlength="400"
            autocomplete="street-address"
            readonly
          >
        </label>
        <label>Telefoon
          <input
            v-model="form.phone"
            maxlength="40"
            type="tel"
            autocomplete="tel"
          >
        </label>
      </div>
      <p
        v-if="fieldError('address')"
        class="pt-error"
      >{{ fieldError('address') }}</p>
      <label>Wanneer komt het u uit? (optioneel)
        <input
          v-model="form.preferred"
          maxlength="300"
          placeholder="Bijv. liefst 's ochtends, niet op woensdag"
        >
      </label>
      <label>Foto's (optioneel, maximaal 6)
        <input
          type="file"
          accept="image/*"
          multiple
          @change="choose"
        >
      </label>
      <div
        v-if="previews.length > 0"
        class="pt-photos pt-photos--small"
      >
        <figure
          v-for="(preview, index) in previews"
          :key="preview"
        >
          <img
            :src="preview"
            :alt="`Foto ${String(index + 1)}`"
          >
        </figure>
      </div>
      <div class="pt-actions">
        <UiButton
          variant="primary"
          type="submit"
          :busy="busy"
        >
          {{ busy && files.length > 0 ? "Foto's uploaden…" : 'Melding versturen' }}
        </UiButton>
        <UiButton @click="emit('close')">
          Annuleren
        </UiButton>
      </div>
      <UiAlert
        v-if="problem || error"
        tone="error"
      >
        {{ problem ?? error }}
      </UiAlert>
    </form>
  </PortalModal>
</template>
