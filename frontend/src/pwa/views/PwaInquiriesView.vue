<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchInquiries, INQUIRIES_PER_PAGE, inquiryTone, type InquirySite, type InquirySummary } from '@/api/inquiries'
import { momentLabel } from '@/api/klanten'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { choiceField, textField, useListAddress } from '@/composables/useListAddress'
import { can, moduleOn } from '@/session'

import { useAppReturn } from '../in-pwa'
import { screenAllowed } from '../pwa-screens'

/*
 * Aanvragen in the mobile app (Melding: TAK-0665): those of both sites in one list, new ones first, starting with what is
 * not closed. A tap opens the conversation (PwaInquiryView).
 */
const MOST_PAGES = 4

const allowed = computed(() => screenAllowed('/aanvragen', can, moduleOn))
const site = ref<InquirySite | ''>('')
const status = ref('open')
const search = ref('')
const items = ref<InquirySummary[]>([])
const total = ref(0)
const loaded = ref(false)
const busy = ref(false)
const failure = ref('')

const siteOptions: { value: InquirySite | ''; label: string }[] = [
  { value: '', label: 'Beide sites' },
  { value: 'aquatechshop', label: 'Aquatechshop' },
  { value: 'aquatechservice', label: 'Aquatechservice' },
]
const statusOptions = [
  { value: 'open', label: 'Wat openstaat' },
  { value: 'nieuw', label: 'Nieuw' },
  { value: 'in_behandeling', label: 'In behandeling' },
  { value: 'wacht_op_klant', label: 'Wacht op klant' },
  { value: 'afgehandeld', label: 'Afgehandeld' },
  { value: 'alles', label: 'Alles' },
]
const empty = computed(() => (search.value.trim() === '' && site.value === '' && status.value === 'open' ? 'Er staat niets open.' : 'Geen aanvragen gevonden.'))

/** How many pages are on the screen. */
let pages = 1
/** Only the answer to the newest request counts. */
let requestNumber = 0

async function fetchPage(page: number, perPage: number, take: (found: InquirySummary[]) => void): Promise<void> {
  const current = ++requestNumber
  busy.value = true
  try {
    const result = await fetchInquiries({ site: site.value, status: status.value, kind: '', search: search.value, page, perPage })
    if (current !== requestNumber) return
    take(result.items)
    total.value = result.total
    failure.value = ''
  } catch (error) {
    if (current !== requestNumber) return
    failure.value = error instanceof ApiError ? error.userMessage : 'De aanvragen konden niet worden geladen.'
  }
  busy.value = false
  loaded.value = true
}

/** From the top, in one request: after coming back as many as there were. */
function load(upTo = 1): Promise<void> {
  return fetchPage(1, upTo * INQUIRIES_PER_PAGE, (found) => {
    items.value = found
    pages = upTo
  })
}

function more(): Promise<void> {
  return fetchPage(pages + 1, INQUIRIES_PER_PAGE, (found) => {
    pages += 1
    // A new aanvraag moves the rest down, so a row can come twice.
    const known = new Set(items.value.map((item) => item.id))
    items.value = [...items.value, ...found.filter((item) => !known.has(item.id))]
  })
}

useListAddress({ zoek: textField(search), site: choiceField(site, siteOptions), status: choiceField(status, statusOptions) }, { load: () => load() })
useAppReturn(() => {
  if (allowed.value) void load(Math.min(MOST_PAGES, pages))
})
onMounted(() => {
  if (allowed.value) void load()
})
</script>

<template>
  <div class="pwa-page">
    <h1 class="pwa-title">
      Aanvragen
    </h1>
    <UiAlert
      v-if="!allowed"
      tone="warning"
    >
      Je rol heeft geen toegang tot aanvragen in de mobiele app.
    </UiAlert>
    <template v-else>
      <UiInput
        id="pwa-aanvragen-zoek"
        v-model="search"
        type="search"
        aria-label="Aanvraag zoeken"
        placeholder="Nummer, naam of bericht"
        autocomplete="off"
      />
      <div class="pwa-row2">
        <UiSelect
          id="pwa-aanvragen-site"
          v-model="site"
          aria-label="Site"
          :options="siteOptions"
        />
        <UiSelect
          id="pwa-aanvragen-status"
          v-model="status"
          aria-label="Status"
          :options="statusOptions"
        />
      </div>
      <UiAlert
        v-if="failure"
        tone="error"
      >
        {{ failure }}
      </UiAlert>
      <p
        v-if="!loaded"
        aria-busy="true"
      >
        Laden…
      </p>
      <UiCard v-else-if="items.length === 0 && !failure">
        <UiEmpty>{{ empty }}</UiEmpty>
      </UiCard>
      <ul
        v-else
        class="pwa-items"
      >
        <li
          v-for="item in items"
          :key="item.id"
        >
          <RouterLink
            class="pwa-item"
            :to="`/aanvragen/${item.id}`"
          >
            <span class="pwa-item-main">
              <strong>{{ item.name }}</strong>
              <span class="excerpt">{{ item.excerpt }}</span>
              <span class="pwa-muted">{{ item.number }} · {{ item.kind_label }} · {{ momentLabel(item.created_at) }}</span>
              <span
                v-if="item.assignee_name"
                class="pwa-muted"
              >Behandelaar: {{ item.assignee_name }}</span>
            </span>
            <span class="pwa-item-side">
              <UiPill :tone="inquiryTone(item.status)">{{ item.status_label }}</UiPill>
            </span>
          </RouterLink>
        </li>
      </ul>
      <UiButton
        v-if="items.length > 0 && items.length < total"
        :busy="busy"
        @click="more"
      >
        Meer tonen ({{ items.length }} van {{ total }})
      </UiButton>
    </template>
  </div>
</template>

<style scoped>
.pwa-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

/* Below 16px an iPhone zooms in on a field. */
.pwa-page :deep(:is(.ui-input, .ui-select)) {
  font-size: 16px;
}

.excerpt {
  display: -webkit-box;
  overflow: hidden;
  overflow-wrap: anywhere;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  line-clamp: 2;
}
</style>
