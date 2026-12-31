<script setup lang="ts">
import { ref } from 'vue'

import { learnFromInquiry, linkLesson, type Inquiry } from '@/api/inquiries'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { useSubmit } from '@/composables/useSubmit'

import LesVelden from './LesVelden.vue'

/** One sentence as a lesson once an aanvraag is closed (Melding: TAK-0627, ADR 0194); skipping it is fine. */
const props = defineProps<{ inquiry: Inquiry }>()
const emit = defineEmits<{ changed: [inquiry: Inquiry] }>()

const question = ref('')
const lesson = ref('')
const skipped = ref(false)
const saving = useSubmit()
const block = useDirtyBlock('Les', () => [question.value, lesson.value])

function clear(): void {
  question.value = ''
  lesson.value = ''
  block.markClean()
}

async function save(): Promise<void> {
  const done = await saving.run(async () => {
    emit('changed', await learnFromInquiry(props.inquiry.id, { question: question.value, lesson: lesson.value }))
  })
  if (done) clear()
}

async function remove(): Promise<void> {
  await saving.run(async () => {
    emit('changed', await linkLesson(props.inquiry.id, null))
  })
}

function skip(): void {
  clear()
  skipped.value = true
}
</script>

<template>
  <UiCard
    v-if="inquiry.lesson || !skipped"
    :title="inquiry.lesson ? 'Geleerd' : 'Wat leren we hiervan?'"
  >
    <UiAlert
      v-if="saving.error.value"
      tone="error"
    >
      {{ saving.error.value }}
    </UiAlert>
    <template v-if="inquiry.lesson">
      <p class="lesson">
        <strong>{{ inquiry.lesson.question }}</strong><br>{{ inquiry.lesson.lesson }}
      </p>
      <UiButton
        :busy="saving.busy.value"
        @click="remove"
      >
        Hoort niet bij deze aanvraag
      </UiButton>
    </template>
    <form
      v-else
      class="stack"
      @submit.prevent="save"
    >
      <LesVelden
        v-model:question="question"
        v-model:lesson="lesson"
        :field-error="saving.fieldError"
      />
      <div class="actions">
        <UiButton
          type="submit"
          variant="primary"
          :busy="saving.busy.value"
          :disabled="question.trim() === '' || lesson.trim() === ''"
        >
          Bewaren
        </UiButton>
        <UiButton @click="skip">
          Overslaan
        </UiButton>
      </div>
    </form>
  </UiCard>
</template>

<style scoped>
.lesson {
  margin: 0 0 12px;
  overflow-wrap: anywhere;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
