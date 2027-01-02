<script setup lang="ts">
import { computed, inject, ref, useId } from 'vue'

import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'

import { BUILDER_KEY } from './builder-key'

/** Asks the address of a link in a text. */
const props = defineProps<{ start: string }>()
const emit = defineEmits<{ choose: [link: string], close: [] }>()

const builder = inject(BUILDER_KEY)
if (builder === undefined) throw new Error('LinkDialog stands outside the page builder')
const { text } = builder

const id = useId()
const link = ref(props.start)
const wrong = ref(false)
const choices = computed(() => text.linkChoices?.value ?? [])

function done(): void {
  const address = link.value.trim()
  wrong.value = address === '' || !text.isLink(address)
  if (!wrong.value) emit('choose', address)
}
</script>

<template>
  <UiDialog
    open
    title="Link toevoegen"
    @update:open="emit('close')"
  >
    <form
      class="sc-field"
      @submit.prevent="done"
    >
      <label :for="id">Adres van de link</label>
      <input
        :id="id"
        v-model="link"
        :list="choices.length ? `${id}-list` : undefined"
        :placeholder="choices.length ? 'Kies een pagina of plak een adres' : 'https://'"
        :aria-describedby="`${id}-hint`"
        :aria-invalid="wrong || undefined"
        autocomplete="off"
      >
      <datalist :id="`${id}-list`">
        <option
          v-for="choice in choices"
          :key="choice.path"
          :value="choice.path"
        >{{ choice.label }}</option>
      </datalist>
      <span
        :id="`${id}-hint`"
        :class="wrong ? 'live-error' : 'sc-hint'"
        :role="wrong ? 'alert' : undefined"
      >{{ text.linkHint }}</span>
    </form>
    <template #actions>
      <UiButton @click="emit('close')">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        @click="done"
      >
        Link toevoegen
      </UiButton>
    </template>
  </UiDialog>
</template>
