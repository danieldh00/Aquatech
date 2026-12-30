<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import type { PriceGroup } from '@/api/price-agreements'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'

/**
 * The dialogs of Beheer > Prijsafspraken: a new group, renaming one, and deleting one (asking where its customers go
 * when it still has customers).
 */

const props = defineProps<{
  mode: 'new' | 'rename' | 'remove'
  group: PriceGroup | null
  groups: readonly PriceGroup[]
  busy: boolean
  error: string | null
}>()

const open = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ save: [name: string]; remove: [moveTo: string | null] }>()

const name = ref('')
const moveTo = ref('')

watch(open, (isOpen) => {
  if (!isOpen) return
  name.value = props.mode === 'rename' ? (props.group?.name ?? '') : ''
  moveTo.value = ''
})

const title = computed(() => {
  if (props.mode === 'new') return 'Nieuwe prijsgroep'
  return props.mode === 'rename' ? 'Prijsgroep hernoemen' : `${props.group?.name ?? ''} verwijderen`
})

const moveOptions = computed(() => [
  { value: '', label: 'Geen prijsgroep (normale prijs)' },
  ...props.groups.filter((group) => group.id !== props.group?.id).map((group) => ({ value: group.id, label: group.name })),
])

function submit(): void {
  if (props.mode === 'remove') emit('remove', moveTo.value === '' ? null : moveTo.value)
  else emit('save', name.value)
}
</script>

<template>
  <UiDialog
    v-model:open="open"
    :title="title"
  >
    <form
      id="price-group-form"
      novalidate
      @submit.prevent="submit"
    >
      <UiField
        v-if="mode !== 'remove'"
        v-slot="field"
        label="Naam"
        :error="error ?? undefined"
        required
      >
        <UiInput
          :id="field.id"
          v-model="name"
          :described-by="field.describedBy"
          :invalid="field.invalid"
          autocomplete="off"
        />
      </UiField>
      <template v-else>
        <p v-if="(group?.customer_count ?? 0) === 0">
          Deze prijsgroep heeft geen klanten. De percentages van de groep gaan mee.
        </p>
        <UiField
          v-else
          v-slot="field"
          label="Klanten verplaatsen naar"
          :status="`${String(group?.customer_count ?? 0)} klanten zitten in deze groep.`"
          :error="error ?? undefined"
        >
          <UiSelect
            :id="field.id"
            v-model="moveTo"
            :options="moveOptions"
            :described-by="field.describedBy"
            :invalid="field.invalid"
          />
        </UiField>
      </template>
    </form>
    <template #actions>
      <UiButton @click="open = false">
        Annuleren
      </UiButton>
      <UiButton
        type="submit"
        form="price-group-form"
        :variant="mode === 'remove' ? 'danger' : 'primary'"
        :busy="busy"
      >
        {{ mode === 'remove' ? 'Verwijderen' : 'Opslaan' }}
      </UiButton>
    </template>
  </UiDialog>
</template>
