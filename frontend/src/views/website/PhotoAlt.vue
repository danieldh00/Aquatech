<script setup lang="ts">
import { ref } from 'vue'

import { describePhoto, type PhotoPlace } from '@/api/website-photos'
import { suggestAlt } from '@/api/website-seo'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

/** The alt text of a photo in the texts of one page. */
const props = defineProps<{ path: string, page: PhotoPlace, ai: boolean }>()
const emit = defineEmits<{ saved: [alt: string] }>()

const alt = ref(props.page.alt ?? '')
const { busy, error, fieldError, run } = useSubmit()
const { dirty, markClean } = useDirtyBlock('alt-teksten', () => alt.value)
markClean()

async function save(): Promise<void> {
  await run(async () => {
    alt.value = await describePhoto({ kind: props.page.kind, id: props.page.id, path: props.path, alt: alt.value })
    markClean()
    emit('saved', alt.value)
  })
}

/** Puts a proposal of AI in the field; a second click asks for another one. */
const asked = ref(false)
async function suggest(): Promise<void> {
  await run(async () => {
    alt.value = await suggestAlt(props.page.kind, props.page.id, props.path, asked.value)
    asked.value = true
  })
}
</script>

<template>
  <form
    class="site-alt"
    novalidate
    @submit.prevent="save"
  >
    <UiField
      v-slot="{ id, describedBy, invalid }"
      label="Alt-tekst"
      :error="fieldError('alt') ?? error ?? undefined"
    >
      <UiInput
        :id="id"
        v-model="alt"
        maxlength="300"
        placeholder="Beschrijf kort wat je ziet"
        :described-by="describedBy"
        :invalid="invalid"
      />
    </UiField>
    <UiButton
      v-if="dirty"
      type="submit"
      variant="primary"
      :busy="busy"
      :aria-label="`Opslaan: alt-tekst voor ${page.label}`"
    >
      Opslaan
    </UiButton>
    <UiButton
      v-if="ai"
      :busy="busy"
      :aria-label="`Voorstel van AI: alt-tekst voor ${page.label}`"
      @click="suggest"
    >
      Voorstel van AI
    </UiButton>
  </form>
</template>

<style scoped>
.site-alt {
  display: grid;
  width: 100%;
  gap: 8px;
  justify-items: start;
}

.site-alt > :first-child {
  width: 100%;
}
</style>
