<script setup lang="ts">
import { createPullToken, fetchPullToken } from '@/api/backups'
import ApiTokenCard from '@/components/ui/ApiTokenCard.vue'

/**
 * Token for the restore test and the copies on the home Proxmox (ADR 0165, 0184, servertaak 0022, 0026): it fetches the newest backups through
 * the pull API and reports the result here. The token can do nothing else.
 */

const origin = window.location.origin
</script>

<template>
  <ApiTokenCard
    title="Hersteltest en kopie op de Proxmox"
    empty-text="Nog geen token: de Proxmox kan nog geen back-ups ophalen."
    paste-hint="zet het op de Proxmox met servertaak 0022 --instellen"
    :load="() => fetchPullToken()"
    :create="() => createPullToken()"
  >
    <p>
      De Proxmox haalt elke week de nieuwste back-up op via <code>{{ origin }}/api/backups</code>, zet hem terug zonder
      internet en meldt de uitkomst hier. Elk uur haalt hij ook de nieuwe back-ups op om te bewaren. Het token kan alleen versleutelde back-ups ophalen en een uitslag melden.
    </p>
  </ApiTokenCard>
</template>
