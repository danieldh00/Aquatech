<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { lookupAddress } from '@/api/klanten'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'

/**
 * Address by postcode and house number (BAG): the three fields fill the address text, which is shown read-only, so it is the BAG text;
 * "Adres handmatig invullen" (only offered when the caller allows it: a customer with a valid foreign VAT number) frees
 * the field for a foreign address. The lookup starts by itself once postcode and house number are
 * complete. Used for the customer address and the delivery address of a quote.
 */
const props = defineProps<{ label: string; error?: string; allowManual?: boolean }>()
const address = defineModel<string>({ required: true })

const postcode = ref('')
const houseNumber = ref('')
const suffix = ref('')
const note = ref<string | null>(null)
/** Typing the address by hand, for a foreign address. */
const manual = ref(false)
let timer: ReturnType<typeof setTimeout> | undefined
let asked = 0

async function find(): Promise<void> {
  const current = ++asked
  try {
    const result = await lookupAddress(postcode.value.replace(/\s/g, ''), houseNumber.value, suffix.value)
    if (current !== asked) return
    if (manual.value) return
    if (result.found && result.text !== undefined) {
      address.value = result.text
      note.value = null
    } else {
      note.value = result.message ?? 'Dit adres staat niet in het BAG.'
    }
  } catch (error) {
    if (current === asked) note.value = error instanceof ApiError ? error.userMessage : 'Opzoeken mislukt.'
  }
}

watch([postcode, houseNumber, suffix], () => {
  clearTimeout(timer)
  if (!/^\d{4}\s?[A-Za-z]{2}$/.test(postcode.value.trim()) || houseNumber.value.trim() === '') return
  timer = setTimeout(() => void find(), 500)
})

watch(
  () => props.allowManual,
  (allowed) => {
    if (!allowed) manual.value = false
  },
)

onBeforeUnmount(() => {
  clearTimeout(timer)
})
</script>

<template>
  <div class="address-lookup">
    <div class="address-lookup__row">
      <UiField
        v-slot="{ id, describedBy }"
        label="Postcode"
      >
        <UiInput
          :id="id"
          v-model="postcode"
          :described-by="describedBy"
          autocomplete="off"
          placeholder="1234 AB"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Huisnr."
      >
        <UiInput
          :id="id"
          v-model="houseNumber"
          inputmode="numeric"
          :described-by="describedBy"
          autocomplete="off"
          placeholder="12"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Toev."
      >
        <UiInput
          :id="id"
          v-model="suffix"
          :described-by="describedBy"
          autocomplete="off"
          placeholder="A"
        />
      </UiField>
    </div>
    <p
      class="address-lookup__note"
      role="status"
    >
      {{ note ?? 'Vul postcode en huisnummer in, het adres volgt vanzelf.' }}
    </p>
    <UiField
      v-slot="{ id, describedBy, invalid }"
      :label="props.label"
      :error="props.error"
    >
      <UiTextarea
        :id="id"
        v-model="address"
        :described-by="describedBy"
        :invalid="invalid"
        :rows="3"
        :readonly="!manual || props.allowManual !== true"
      />
    </UiField>
    <label
      v-if="props.allowManual === true"
      class="address-lookup__manual"
    >
      <input
        v-model="manual"
        type="checkbox"
      >
      Adres handmatig invullen
    </label>
  </div>
</template>

<style scoped>
.address-lookup {
  display: grid;
  gap: 8px;
}

.address-lookup__row {
  display: grid;
  grid-template-columns: 2fr 1fr 1fr;
  gap: 12px;
}

.address-lookup__manual {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 0.875rem;
}

.address-lookup__manual input {
  width: 24px;
  height: 24px;
}

.address-lookup__note {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}
</style>
