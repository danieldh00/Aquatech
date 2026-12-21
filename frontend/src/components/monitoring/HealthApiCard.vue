<script setup lang="ts">
import { createHealthToken, fetchHealthToken } from '@/api/monitoring'
import ApiTokenCard from '@/components/ui/ApiTokenCard.vue'

/**
 * Health API for the owner's dashboard (Melding: TAK-0314): the bearer token (ApiTokenCard) and the two addresses
 * the dashboard calls.
 */

const origin = window.location.origin
const healthUrl = `${origin}/health`
const logsUrl = `${origin}/health/logs`
</script>

<template>
  <ApiTokenCard
    title="Health-API (statusmonitor)"
    empty-text="Nog geen token: de health-API weigert elke aanvraag."
    paste-hint="plak het in het dashboard"
    :load="() => fetchHealthToken()"
    :create="() => createHealthToken()"
  >
    <p>
      Het dashboard controleert elke 15 minuten <code>{{ healthUrl }}</code> en leest dringende logregels via
      <code>{{ logsUrl }}</code>, met dit token als <code>Authorization: Bearer</code>.
    </p>
  </ApiTokenCard>
</template>
