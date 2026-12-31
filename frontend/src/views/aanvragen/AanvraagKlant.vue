<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'

import { fetchCustomers, type Customer } from '@/api/klanten'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'

/** Links the aanvraag to a customer by searching, or takes the link away (`choose` with null). */
defineProps<{ linked: boolean; busy: boolean }>()
const emit = defineEmits<{ choose: [customerId: string | null] }>()

const search = ref('')
const results = ref<Customer[]>([])
const nothing = ref(false)
const failed = ref(false)
let timer: ReturnType<typeof setTimeout> | undefined
/** Only the answer to the last search counts. */
let searchNumber = 0

watch(search, (text) => {
  clearTimeout(timer)
  const current = ++searchNumber
  nothing.value = false
  failed.value = false
  if (text.trim().length < 2) {
    results.value = []
    return
  }
  timer = setTimeout(() => {
    void find(text, current)
  }, 300)
})

async function find(text: string, current: number): Promise<void> {
  try {
    const found = (await fetchCustomers({ search: text, perPage: 8 })).data
    if (current !== searchNumber) return
    results.value = found
    nothing.value = found.length === 0
    failed.value = false
  } catch {
    if (current === searchNumber) failed.value = true
  }
}

onBeforeUnmount(() => {
  clearTimeout(timer)
})

function choose(customer: Customer): void {
  search.value = ''
  results.value = []
  emit('choose', customer.id)
}
</script>

<template>
  <UiField
    v-slot="{ id }"
    :label="linked ? 'Andere klant kiezen' : 'Klant zoeken'"
  >
    <UiInput
      :id="id"
      v-model="search"
      type="search"
      placeholder="Naam, e-mail of plaats"
      autocomplete="off"
    />
  </UiField>
  <ul
    v-if="results.length > 0"
    class="results"
  >
    <li
      v-for="customer in results"
      :key="customer.id"
    >
      <UiButton
        variant="ghost"
        :disabled="busy"
        @click="choose(customer)"
      >
        {{ customer.company_name || customer.name }}{{ customer.email ? ` · ${customer.email}` : '' }}
      </UiButton>
    </li>
  </ul>
  <p
    v-else-if="failed"
    role="alert"
  >
    Zoeken is niet gelukt. Probeer het opnieuw.
  </p>
  <p
    v-else-if="nothing"
    role="status"
  >
    Geen klant gevonden.
  </p>
  <UiButton
    v-if="linked"
    :disabled="busy"
    @click="emit('choose', null)"
  >
    Ontkoppelen
  </UiButton>
</template>

<style scoped>
.results {
  margin: 0;
  padding: 0;
  list-style: none;
}

.results :deep(.ui-button) {
  max-width: 100%;
  overflow-wrap: anywhere;
  text-align: left;
  white-space: normal;
}
</style>
