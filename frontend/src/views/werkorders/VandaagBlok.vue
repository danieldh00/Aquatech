<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { addHours, addMaterial, fetchMyDay, type MyDay, type MyDayItem } from '@/api/workorders'
import { cachedMyDay, flushBookings, isOffline, queuedBookings, rememberMyDay } from '@/offline/werkorders-offline'
import { session } from '@/session'

import '../dashboard/dashboard.css'

/**
 * Block Vandaag on the start screen (ADR 0081), laid out like the old app: a card per job of the chosen day with
 * time, status, address with route, contact, notes, progress and buttons, browsing per day and "Hele ploeg" for
 * the whole crew. Without a connection it shows the last fetched day (ADR 0082); opening it also sends bookings that
 * wait for a connection.
 */
const ALL_KEY = 'aquatech_today_all'
const STATUSES: Readonly<Record<string, string>> = { open: 'Nieuw', gepland: 'Gepland', bezig: 'In uitvoering', gereed: 'Gereed', geannuleerd: 'Geannuleerd' }
const APPOINTMENT_STATES: Readonly<Record<string, string>> = { wacht: 'Wacht op klant', bevestigd: 'Bevestigd door klant', ander_moment: 'Klant vraagt ander moment' }

const day = ref<MyDay | null>(null)
const date = ref('')
const all = ref(readAll())
const loadError = ref<string | null>(null)
const offlineSince = ref<string | null>(null)
let request = 0

/** The remembered choice "Hele ploeg"; storage can be blocked. */
function readAll(): boolean {
  try {
    return localStorage.getItem(ALL_KEY) === '1'
  } catch {
    return false
  }
}

/** Adds days to a YYYY-MM-DD date. */
function addDays(value: string, count: number): string {
  const moment = new Date(`${value}T00:00:00Z`)
  moment.setUTCDate(moment.getUTCDate() + count)
  return moment.toISOString().slice(0, 10)
}

/** The date in full, for example "donderdag 22 oktober". */
function longDate(value: string): string {
  return new Date(`${value}T12:00:00Z`).toLocaleDateString('nl-NL', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' })
}

/** The date short, for example "do 22 okt". */
function shortDate(value: string): string {
  return new Date(`${value}T12:00:00Z`).toLocaleDateString('nl-NL', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' })
}

const today = computed(() => day.value?.today ?? '')
const label = computed(() => {
  if (date.value === today.value) return 'Vandaag'
  if (date.value === addDays(today.value, 1)) return 'Morgen'
  if (date.value === addDays(today.value, -1)) return 'Gisteren'
  const text = longDate(date.value)
  return text.charAt(0).toUpperCase() + text.slice(1)
})
const klussen = computed(() => {
  const count = day.value?.items.length ?? 0
  return count === 0 ? '' : `${String(count)} klus${count === 1 ? '' : 'sen'}`
})
const named = computed(() => ['Vandaag', 'Morgen', 'Gisteren'].includes(label.value))

/** Time of a job: "08:00–12:00", or "Hele dag" without a start time. */
function timeOf(item: MyDayItem): string {
  if (!item.start_time) return 'Hele dag'
  return item.end_time ? `${item.start_time}–${item.end_time}` : item.start_time
}

/** Link to a route in Google Maps for an address. */
function mapsUrl(address: string): string {
  return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(address)}`
}

/** Phone number as a tel: link. */
function telUrl(phone: string): string {
  return `tel:${phone.replace(/[^\d+]/g, '')}`
}

/** "WO-2026-0001 · dag 2 van 3 · Jan Jansen" under the title of a card. */
function subtitle(item: MyDayItem): string {
  return [item.number, item.total_days > 1 ? `dag ${String(item.day_number)} van ${String(item.total_days)}` : '', all.value ? (item.assignee_name ?? 'Nog niet toegewezen') : '']
    .filter((part) => part !== '')
    .join(' · ')
}

/** The notes of a job: what is needed on site and the instructions or summary. */
function notesOf(item: MyDayItem): string[] {
  return [item.site_notes, item.instructions ?? item.summary].filter((note): note is string => note !== null && note !== '')
}

/** Fetches the chosen day; an older answer is ignored. */
async function load(): Promise<void> {
  const mine = ++request
  const userId = session.user?.id ?? ''
  try {
    const answer = await fetchMyDay({ date: date.value === '' ? undefined : date.value, all: all.value })
    if (mine !== request) return
    day.value = answer
    if (date.value === '') date.value = answer.date
    loadError.value = null
    offlineSince.value = null
    if (userId !== '' && !all.value && answer.date === answer.today) rememberMyDay(userId, answer)
  } catch (error) {
    if (mine !== request) return
    const cached = isOffline(error) && userId !== '' ? cachedMyDay(userId) : null
    if (cached) {
      day.value = cached.value
      date.value = cached.value.date
      offlineSince.value = new Date(cached.at).toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short' })
    } else {
      loadError.value = 'Kan de planning nu niet laden.'
    }
  }
}

/** Moves to another day (0 = back to today). */
function go(step: number): void {
  date.value = step === 0 ? today.value : addDays(date.value, step)
  void load()
}

/** Switches between my jobs and the whole crew and remembers it. */
function toggleAll(event: Event): void {
  all.value = event.target instanceof HTMLInputElement && event.target.checked
  try {
    localStorage.setItem(ALL_KEY, all.value ? '1' : '0')
  } catch {
    // No storage: the choice just does not survive a reload.
  }
  void load()
}

onMounted(async () => {
  await load()
  const userId = session.user?.id ?? ''
  if (userId !== '' && offlineSince.value === null && queuedBookings(userId).length > 0) {
    await flushBookings(userId, { hours: (workOrderId, input) => addHours(workOrderId, input), material: (workOrderId, input) => addMaterial(workOrderId, input) })
  }
})
</script>

<template>
  <section class="today">
    <p
      v-if="offlineSince"
      class="muted"
      role="status"
    >
      Geen verbinding: dit is je werk zoals het om {{ offlineSince }} was.
    </p>
    <template v-if="loadError">
      <h2>Vandaag</h2>
      <p
        class="muted"
        role="alert"
      >
        {{ loadError }}
      </p>
    </template>
    <template v-else-if="day !== null">
      <div class="today-head">
        <h2>
          {{ label }}<template v-if="named">
            {{ ' ' }}<span class="today-date">{{ longDate(date) }}</span>
          </template>
        </h2>
        <div class="today-nav">
          <button
            type="button"
            class="btn"
            data-day="-1"
            aria-label="Vorige dag"
            @click="go(-1)"
          >
            ‹
          </button>
          <button
            type="button"
            class="btn"
            data-day="0"
            :disabled="date === today"
            @click="go(0)"
          >
            Vandaag
          </button>
          <button
            type="button"
            class="btn"
            data-day="1"
            aria-label="Volgende dag"
            @click="go(1)"
          >
            ›
          </button>
        </div>
      </div>
      <div class="today-tools">
        <label class="chk"><input
          type="checkbox"
          :checked="all"
          @change="toggleAll"
        > Hele ploeg</label>
        <span class="muted">{{ klussen }}</span>
        <RouterLink
          class="today-link"
          :to="{ name: 'planning' }"
        >
          Planning →
        </RouterLink>
      </div>
      <div
        v-if="day.items.length > 0"
        class="jobs"
      >
        <article
          v-for="item in day.items"
          :key="item.id"
          class="job"
          :class="`st-${item.status}`"
        >
          <div class="job-head">
            <span class="job-time">{{ timeOf(item) }}</span>
            <span
              class="pill"
              :class="`wo-${item.status}`"
            >{{ STATUSES[item.status] ?? item.status }}</span>
          </div>
          <div class="job-title">
            {{ item.customer_name ?? item.title ?? 'Werkorder' }}
          </div>
          <div class="job-sub">
            {{ subtitle(item) }}
          </div>
          <a
            v-if="item.address"
            class="job-addr"
            :href="mapsUrl(item.address)"
            target="_blank"
            rel="noopener"
          >{{ item.address }}</a>
          <div
            v-if="item.contact || item.phone"
            class="job-contact"
          >
            {{ item.contact }}<template v-if="item.contact && item.phone"> · </template><a
              v-if="item.phone"
              :href="telUrl(item.phone)"
            >{{ item.phone }}</a>
          </div>
          <div v-if="item.appointment_state && APPOINTMENT_STATES[item.appointment_state]">
            <span
              class="pill"
              :class="`appt-${item.appointment_state}`"
            >{{ APPOINTMENT_STATES[item.appointment_state] }}</span>
          </div>
          <p
            v-for="note in notesOf(item)"
            :key="note"
            class="job-note"
          >
            {{ note }}
          </p>
          <div
            v-if="item.progress.steps > 0"
            class="job-progress"
          >
            <span class="bar"><progress
              max="100"
              :value="item.progress.pct"
            /></span><span>{{ item.progress.done }}/{{ item.progress.steps }} stappen</span>
          </div>
          <div class="job-actions">
            <RouterLink
              class="btn primary"
              :to="{ name: 'workorder', params: { id: item.id } }"
            >
              Werkorder openen
            </RouterLink>
            <RouterLink
              class="btn"
              :to="{ name: 'workorder', params: { id: item.id }, hash: '#fotos' }"
            >
              Foto's{{ item.photos > 0 ? ` (${item.photos})` : '' }}
            </RouterLink>
            <a
              v-if="item.address"
              class="btn"
              :href="mapsUrl(item.address)"
              target="_blank"
              rel="noopener"
            >Route</a>
            <a
              v-if="item.phone"
              class="btn"
              :href="telUrl(item.phone)"
            >Bellen</a>
          </div>
        </article>
      </div>
      <div
        v-else
        class="job-empty"
      >
        <p>{{ all ? 'Er staat niets gepland' : 'Er staat niets op je naam' }} {{ named ? label.toLowerCase() : `op ${longDate(date)}` }}.</p>
        <RouterLink
          v-if="day.next"
          class="tile job-next"
          :to="{ name: 'workorder', params: { id: day.next.id } }"
        >
          <span class="tile-text"><span class="tile-title">Volgende klus: {{ shortDate(day.next.planned_date ?? date) }}<template v-if="day.next.start_time">, {{ day.next.start_time }}</template></span>
            <span class="tile-desc">{{ [day.next.customer_name ?? day.next.title, day.next.address].filter(Boolean).join(' · ') }}</span></span>
        </RouterLink>
      </div>
    </template>
    <template v-else>
      <h2>Vandaag</h2>
      <p class="muted">
        Laden…
      </p>
    </template>
  </section>
</template>
