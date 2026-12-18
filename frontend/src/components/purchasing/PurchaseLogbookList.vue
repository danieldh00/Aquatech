<script setup lang="ts">
import { RouterLink, type RouteLocationRaw } from 'vue-router'

import { DATE_LABELS, type DateChange, type TimelineEvent } from '@/api/order-timeline'
import { ORDER_PHOTO_KINDS, orderPhotoUrl } from '@/api/order-photos'
import { formatDate } from '@/api/purchasing'
import { TOPIC_LABELS } from '@/pwa/conversation-text'

/**
 * The lines of a purchase-order or supplier logbook (Melding: TAK-0036), newest first: conversations, status buttons,
 * date changes (with the old date) and photos as a thumbnail that opens the picture. Shared by the order and supplier
 * screens on the pc and in the mobile app. In a supplier logbook (`orderLink` given) every line names its order.
 */
const props = defineProps<{
  events: readonly TimelineEvent[]
  /** The order of an order logbook; a supplier logbook takes the order of each line. */
  orderId?: string
  /** Where the order number of a line links to; without it the number is not shown. */
  orderLink?: (orderId: string) => RouteLocationRaw
}>()

const timeFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium', timeStyle: 'short' })
const CHANNEL_LABELS: Record<string, string> = { whatsapp: 'WhatsApp', plakken: 'geplakt', handmatig: 'getypt' }

/** The heading of a conversation or photo line: "Gesprek · Nieuwe datum · WhatsApp", "Foto · Schade"; empty for other lines. */
function title(event: TimelineEvent): string {
  if (event.kind === 'foto') return `Foto · ${(ORDER_PHOTO_KINDS as Record<string, string>)[event.topic] ?? event.topic}`
  if (event.kind !== 'gesprek') return ''
  const topic = (TOPIC_LABELS as Record<string, string>)[event.topic] ?? ''
  return ['Gesprek', topic, CHANNEL_LABELS[event.channel] ?? ''].filter((part) => part !== '').join(' · ')
}

/** "Aankomst: 18 dec 2026 (was 12 dec 2026)". */
function changeText(change: DateChange): string {
  const label = (DATE_LABELS as Record<string, string>)[change.field] ?? change.field
  const was = change.from === null ? '' : ` (was ${formatDate(change.from)})`
  return `${label}: ${change.to === null ? 'leeg' : formatDate(change.to)}${was}`
}

/** The order a line's photo belongs to: the line's own order in a supplier logbook, else the order of the screen. */
function photoOrder(event: TimelineEvent): string {
  return event.order_id ?? props.orderId ?? ''
}
</script>

<template>
  <p
    v-if="events.length === 0"
    class="log-empty"
  >
    Nog niets vastgelegd.
  </p>
  <ol
    v-else
    class="log"
  >
    <li
      v-for="event in events"
      :key="event.id"
    >
      <span class="log-meta">
        {{ timeFormat.format(new Date(event.occurred_at)) }}<template v-if="event.by"> · {{ event.by }}</template>
        <template v-if="orderLink && event.order_id">
          · <RouterLink :to="orderLink(event.order_id)">{{ event.order_number || 'Inkooporder' }}</RouterLink>
        </template>
      </span>
      <strong v-if="title(event)">{{ title(event) }}</strong>
      <span v-if="event.body">{{ event.body }}</span>
      <a
        v-if="event.photo_id && photoOrder(event) !== ''"
        class="log-photo"
        :href="orderPhotoUrl('order', photoOrder(event), event.photo_id, false)"
        target="_blank"
        rel="noopener"
      ><img
        :src="orderPhotoUrl('order', photoOrder(event), event.photo_id, true)"
        :alt="title(event)"
        loading="lazy"
      ></a>
      <span
        v-for="change in event.changes"
        :key="change.field"
      >{{ changeText(change) }}</span>
    </li>
  </ol>
</template>

<style scoped>
.log {
  display: flex;
  flex-direction: column;
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.log li {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
  overflow-wrap: anywhere;
  padding-bottom: 12px;
  border-bottom: 1px solid var(--color-border);
}

.log li:last-child {
  padding-bottom: 0;
  border-bottom: 0;
}

.log-meta,
.log-empty {
  margin: 0;
  font-size: 13px;
  color: var(--color-text-muted);
}

.log-photo img {
  display: block;
  width: 96px;
  height: 96px;
  margin-top: 4px;
  object-fit: cover;
  border: 1px solid var(--color-border);
  border-radius: 6px;
}
</style>
