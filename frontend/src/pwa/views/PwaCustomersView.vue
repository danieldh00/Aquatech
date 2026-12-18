<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchCustomers, type Customer } from '@/api/klanten'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import { can, moduleOn } from '@/session'

import { screenAllowed } from '../pwa-screens'

/*
 * Klant opzoeken in the mobile app (Melding: TAK-0036): search on name, company, address, phone or e-mail; a tap opens
 * the customer with buttons to call, mail and navigate. Uses the customer list of the API (right Klanten).
 */
const PAUSE_MS = 250
const allowed = computed(() => screenAllowed('/klanten', can, moduleOn))
const text = ref('')
const customers = ref<Customer[]>([])
const total = ref(0)
const loaded = ref(false)
const failure = ref('')
let timer: ReturnType<typeof setTimeout> | undefined

async function load(): Promise<void> {
  try {
    const page = await fetchCustomers({ search: text.value, perPage: 30 })
    customers.value = page.data
    total.value = page.total
    failure.value = ''
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'De klanten konden niet worden geladen.'
  }
  loaded.value = true
}

/** Waits for a short pause in typing before asking the server. */
function onInput(): void {
  clearTimeout(timer)
  timer = setTimeout(() => void load(), PAUSE_MS)
}

onMounted(() => {
  if (allowed.value) void load()
})
onBeforeUnmount(() => { clearTimeout(timer) })
</script>

<template>
  <div class="pwa-page">
    <h1 class="pwa-title">
      Klanten
    </h1>
    <UiAlert
      v-if="!allowed"
      tone="warning"
    >
      Je rol heeft geen toegang tot klanten in de mobiele app.
    </UiAlert>
    <template v-else>
      <input
        v-model="text"
        class="pwa-search-field"
        type="search"
        inputmode="search"
        placeholder="Naam, adres, telefoon of e-mail"
        aria-label="Klant zoeken"
        autocomplete="off"
        @input="onInput"
      >
      <UiAlert
        v-if="failure"
        tone="error"
      >
        {{ failure }}
      </UiAlert>
      <UiCard v-else-if="loaded && customers.length === 0">
        <UiEmpty>Geen klanten gevonden.</UiEmpty>
      </UiCard>
      <ul
        v-else
        class="pwa-items"
      >
        <li
          v-for="customer in customers"
          :key="customer.id"
        >
          <RouterLink
            class="pwa-item"
            :to="`/klanten/${customer.id}`"
          >
            <span class="pwa-item-main">
              <strong>{{ customer.company_name || customer.name }}</strong>
              <span
                v-if="customer.company_name"
                class="pwa-muted"
              >{{ customer.name }}</span>
              <span
                v-if="customer.address"
                class="pwa-muted"
              >{{ customer.address }}</span>
            </span>
            <span class="pwa-item-side pwa-muted">{{ customer.phone ?? '' }}</span>
          </RouterLink>
        </li>
      </ul>
      <p
        v-if="total > customers.length"
        class="pwa-muted"
      >
        {{ customers.length }} van {{ total }}; zoek verder om er minder te zien.
      </p>
    </template>
  </div>
</template>

<style scoped>
.pwa-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.pwa-search-field {
  width: 100%;
  min-height: 48px;
  padding: 0 14px;
  font: inherit;
  font-size: 16px;
  color: var(--color-text);
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: 24px;
}
</style>
