<script setup lang="ts">
import { ref } from 'vue'

import { decideSpecDrafts, type SpecDraftsDecided } from '@/api/articleMedia'
import type { SpecDraft } from '@/api/articles'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { useSubmit } from '@/composables/useSubmit'

import { allMessages } from './submit-errors'

/**
 * Card "Kenmerken controleren" (Melding: TAK-0311, S-04): specifications that the AI found wait here with their source
 * and quote. They are not in the webshop until an admin accepts them; "Weg" drops one for good.
 */

const props = defineProps<{ articleId: string; drafts: ReadonlyArray<SpecDraft> }>()
const emit = defineEmits<{ decided: [result: SpecDraftsDecided] }>()

const submit = useSubmit()
const note = ref('')

async function decide(action: 'accept' | 'reject', names: string[] = []): Promise<void> {
  note.value = ''
  await submit.run(async () => {
    const result = await decideSpecDrafts(props.articleId, action, names)
    note.value = action === 'accept'
      ? `${String(result.accepted)} kenmerk(en) geaccepteerd: ze staan nu in de webshop.`
      : `${String(result.rejected)} kenmerk(en) weggegooid.`
    emit('decided', result)
  })
}
</script>

<template>
  <UiCard title="Kenmerken controleren">
    <div class="drafts">
      <UiAlert
        v-for="message in allMessages(submit.error.value, submit.fieldErrors.value)"
        :key="message"
        tone="error"
      >
        {{ message }}
      </UiAlert>
      <p
        v-if="note"
        role="status"
        class="drafts__note"
      >
        {{ note }}
      </p>
      <template v-if="drafts.length > 0">
        <p class="drafts__intro">
          De AI vond {{ drafts.length }} {{ drafts.length === 1 ? 'kenmerk' : 'kenmerken' }}. Ze staan pas in de webshop als je ze accepteert.
        </p>
        <ul
          class="drafts__list"
          aria-label="Kenmerken die gecontroleerd moeten worden"
        >
          <li
            v-for="draft in drafts"
            :key="draft.name"
            class="drafts__row"
          >
            <div class="drafts__text">
              <strong>{{ draft.name }}:</strong> {{ draft.value }}
              <UiPill tone="warning">
                Concept (AI)
              </UiPill>
              <span class="drafts__source">
                <a
                  v-if="draft.source.startsWith('https://')"
                  :href="draft.source"
                  target="_blank"
                  rel="noopener noreferrer"
                >{{ draft.source }}</a>
                <template v-else>{{ draft.source }}</template>
                <q>{{ draft.quote }}</q>
              </span>
            </div>
            <div class="drafts__actions">
              <UiButton
                variant="primary"
                :busy="submit.busy.value"
                @click="decide('accept', [draft.name])"
              >
                Accepteren
              </UiButton>
              <UiButton
                variant="ghost"
                :busy="submit.busy.value"
                @click="decide('reject', [draft.name])"
              >
                Weg
              </UiButton>
            </div>
          </li>
        </ul>
        <div class="drafts__all">
          <UiButton
            variant="primary"
            :busy="submit.busy.value"
            @click="decide('accept')"
          >
            Alles accepteren
          </UiButton>
          <UiButton
            :busy="submit.busy.value"
            @click="decide('reject')"
          >
            Alles weggooien
          </UiButton>
        </div>
      </template>
    </div>
  </UiCard>
</template>

<style scoped>
.drafts {
  display: grid;
  gap: 12px;
}

.drafts__intro,
.drafts__note {
  margin: 0;
}

.drafts__list {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.drafts__row {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 16px;
  align-items: center;
  justify-content: space-between;
  padding: 8px 12px;
  border: 1px solid var(--color-border);
  border-radius: 4px;
}

.drafts__text {
  display: grid;
  gap: 4px;
  min-width: 0;
  overflow-wrap: anywhere;
}

.drafts__source {
  display: grid;
  gap: 2px;
  color: var(--color-text-muted);
  font-size: 0.875rem;
}

.drafts__actions,
.drafts__all {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
