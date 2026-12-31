<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { openTasks, refreshTasks, resendMail, taskTotal } from '@/api/tasks'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import { useSubmit } from '@/composables/useSubmit'
import { ofBothParts } from '@/part'

import './dashboard.css'

/* Block "Openstaande taken" of the dashboard, like the old app: per task the count, a link and the oldest five. */
onMounted(() => void refreshTasks())

/** The undelivered mail that is about to be sent again; the dialog asks first, because a customer gets it. */
const asking = ref<{ label: string; resend: string; to: string } | null>(null)
const askOpen = ref(false)
const sending = useSubmit()

function ask(label: string, resend: string, to: string): void {
  sending.error.value = null
  asking.value = { label, resend, to }
  askOpen.value = true
}

async function sendAgain(): Promise<void> {
  const mail = asking.value
  if (mail === null) return
  if (!(await sending.run(() => resendMail(mail.resend)))) return
  askOpen.value = false
  await refreshTasks()
}
</script>

<template>
  <section
    v-if="openTasks.tasks.length > 0"
    class="tasks"
  >
    <h2>Openstaande taken <span class="tasks-count">{{ taskTotal(openTasks.tasks) }}</span></h2>
    <div class="tasks-grid">
      <section
        v-for="task in openTasks.tasks"
        :key="task.key"
        class="task"
      >
        <RouterLink
          class="task-head"
          :to="ofBothParts(task.route)"
        >
          <span class="task-title">{{ task.title }}</span><span class="task-badge">{{ task.count }}</span>
        </RouterLink>
        <ul
          v-if="task.items.length > 0"
          class="task-items"
        >
          <li
            v-for="item in task.items"
            :key="item.route"
          >
            <RouterLink :to="item.route">
              <span class="task-label">{{ item.label }}</span><span class="task-meta">{{ item.meta }}</span>
            </RouterLink>
            <UiButton
              v-if="item.resend"
              class="task-resend"
              :aria-label="`${item.label} opnieuw versturen`"
              @click="ask(item.label, item.resend, item.to ?? '')"
            >
              Opnieuw versturen
            </UiButton>
          </li>
        </ul>
        <p
          v-if="task.count > task.items.length && task.items.length > 0"
          class="task-more"
        >
          <RouterLink :to="ofBothParts(task.route)">
            Alle {{ task.count }} bekijken →
          </RouterLink>
        </p>
      </section>
    </div>
  </section>

  <UiDialog
    v-model:open="askOpen"
    title="E-mail opnieuw versturen?"
  >
    <p>{{ asking?.label }} gaat opnieuw naar {{ asking?.to || 'hetzelfde e-mailadres' }}, met de standaardtekst. Klopt het adres niet? Pas het dan eerst aan via de regel in de lijst.</p>
    <UiAlert
      v-if="sending.error.value"
      tone="error"
    >
      {{ sending.error.value }}
    </UiAlert>
    <template #actions>
      <UiButton @click="askOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        :busy="sending.busy.value"
        @click="sendAgain"
      >
        Versturen
      </UiButton>
    </template>
  </UiDialog>
</template>
