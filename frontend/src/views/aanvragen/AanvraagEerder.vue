<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchEarlier, linkLesson, type EarlierInquiries, type Inquiry, type InquiryLesson } from '@/api/inquiries'
import { momentLabel } from '@/api/klanten'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'

/**
 * "Eerder gehad" (Melding: TAK-0627, ADR 0194): lessons that fit this aanvraag, and earlier ones of the same customer, about
 * the same article or with the same words. Using a lesson also counts it for this aanvraag.
 */
const props = defineProps<{ inquiry: Inquiry; canReply: boolean }>()
const emit = defineEmits<{ changed: [inquiry: Inquiry]; use: [text: string] }>()

const earlier = ref<EarlierInquiries | null>(null)
const loadError = ref<string | null>(null)
const linking = useSubmit()

onMounted(async () => {
  try {
    earlier.value = await fetchEarlier(props.inquiry.id)
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

async function use(lesson: InquiryLesson): Promise<void> {
  if (props.canReply) emit('use', lesson.lesson)
  if (props.inquiry.lesson?.id === lesson.id) return
  await linking.run(async () => {
    const changed = await linkLesson(props.inquiry.id, lesson.id)
    if (changed.lesson !== null) lesson.uses = changed.lesson.uses
    emit('changed', changed)
  })
}
</script>

<template>
  <UiCard title="Eerder gehad">
    <UiAlert
      v-if="loadError ?? linking.error.value"
      tone="error"
    >
      {{ loadError ?? linking.error.value }}
    </UiAlert>
    <p
      v-else-if="earlier === null"
      aria-busy="true"
    >
      Zoeken…
    </p>
    <p
      v-else-if="earlier.lessons.length === 0 && earlier.inquiries.length === 0"
      class="muted"
    >
      Nog niets gevonden dat hierop lijkt.
    </p>
    <div
      v-if="earlier"
      class="list"
    >
      <div
        v-for="lesson in earlier.lessons"
        :key="lesson.id"
        class="lesson"
      >
        <p>
          <UiPill>
            {{ lesson.uses }} keer
          </UiPill>
          {{ lesson.question }}
        </p>
        <p><strong>Geleerd:</strong> {{ lesson.lesson }}</p>
        <UiButton
          v-if="can('klanten.bewerken') && (canReply || inquiry.lesson?.id !== lesson.id)"
          :busy="linking.busy.value"
          @click="use(lesson)"
        >
          {{ canReply ? 'Gebruik in antwoord' : 'Hoort bij deze aanvraag' }}
        </UiButton>
      </div>
      <div
        v-for="one in earlier.inquiries"
        :key="one.id"
      >
        <p>
          <RouterLink :to="{ name: 'inquiry', params: { site: one.site, id: one.id } }">
            {{ one.number }}
          </RouterLink>
          · {{ momentLabel(one.created_at) }} · {{ one.status_label }}
        </p>
        <p>{{ one.excerpt }}</p>
        <p class="muted">
          {{ one.reason }}{{ one.lesson ? `. Geleerd: ${one.lesson}` : '' }}
        </p>
      </div>
    </div>
  </UiCard>
</template>

<style scoped>
.list {
  display: grid;
  gap: 14px;
  overflow-wrap: anywhere;
}

.list p {
  margin: 0 0 4px;
}

.lesson {
  padding: 12px 14px;
  border-radius: var(--radius-md);
  background: var(--color-info-soft);
}

.lesson :deep(.ui-button) {
  margin-top: 6px;
}

.muted {
  color: var(--color-text-muted);
}
</style>
