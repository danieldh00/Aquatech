<script setup lang="ts">
import { computed, ref } from 'vue'

import { applySizeConversion, fetchSizePreview, type SizePreview } from '@/api/articleSizes'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import { can } from '@/session'

/**
 * Card "Maten omzetten" (TAK-0141): sizes made of a diameter and a thread size become "<diameter> x <thread>"
 * ("16 mm 1/2" → "16 x 1/2"). The admin first sees old and new text per article and confirms what is converted.
 * Three-dimension sizes are never touched.
 */
const preview = ref<SizePreview | null>(null)
const chosen = ref<Set<string>>(new Set())
const busy = ref(false)
const error = ref<string | null>(null)
const notice = ref<string | null>(null)

const count = computed(() => chosen.value.size)

/** Turns an API failure into text for the alert. */
function messageOf(caught: unknown): string {
  return caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
}

/** Loads the preview and ticks every article. */
async function check(): Promise<void> {
  busy.value = true
  error.value = null
  notice.value = null
  try {
    preview.value = await fetchSizePreview()
    chosen.value = new Set(preview.value.items.map((item) => item.id))
  } catch (caught) {
    error.value = messageOf(caught)
  } finally {
    busy.value = false
  }
}

/** Ticks or unticks one article; a main product takes its sub-articles along, so they never differ. */
function toggle(id: string): void {
  const next = new Set(chosen.value)
  const on = !next.delete(id)
  const ids = [id, ...(preview.value?.items.filter((item) => item.group_id === id).map((item) => item.id) ?? [])]
  for (const target of ids) {
    if (on) next.add(target)
    else next.delete(target)
  }
  chosen.value = next
}

/** Converts the ticked articles and reloads the preview. */
async function apply(): Promise<void> {
  busy.value = true
  error.value = null
  try {
    const outcome = await applySizeConversion([...chosen.value])
    const skipped = outcome.skipped.map((line) => `${line.code}: ${line.reason}`)
    notice.value = `${String(outcome.converted)} ${outcome.converted === 1 ? 'artikel omgezet' : 'artikelen omgezet'}.${skipped.length > 0 ? ` Overgeslagen: ${skipped.join(' ')}` : ''}`
    preview.value = await fetchSizePreview()
    chosen.value = new Set(preview.value.items.map((item) => item.id))
  } catch (caught) {
    error.value = messageOf(caught)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <UiCard title="Maten omzetten">
    <p>
      Een maat van een diameter en een draadmaat staat overal als <strong>16 x 1/2</strong> (geen "mm", geen sterretje, geen inchteken).
      Controleer eerst wat er verandert; maten van drie afmetingen (63 × 32 × 63 mm) blijven zoals ze zijn.
    </p>
    <UiButton
      :busy="busy && preview === null"
      @click="check"
    >
      Maten controleren
    </UiButton>
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>
    <UiAlert
      v-if="notice"
      tone="info"
    >
      {{ notice }}
    </UiAlert>
    <p v-if="preview && preview.items.length === 0">
      Alle maten staan al in de vaste notatie.
    </p>
    <template v-else-if="preview">
      <p v-if="preview.total > preview.items.length">
        {{ preview.total }} artikelen veranderen; hier de eerste {{ preview.items.length }}. Zet ze om en controleer daarna opnieuw.
      </p>
      <div class="table-scroll">
        <table class="grid">
          <thead>
            <tr>
              <th />
              <th>Code</th>
              <th>Veld</th>
              <th>Nu</th>
              <th>Wordt</th>
            </tr>
          </thead>
          <tbody>
            <template
              v-for="item in preview.items"
              :key="item.id"
            >
              <tr
                v-for="(change, index) in item.changes"
                :key="`${item.id}-${String(index)}`"
              >
                <td>
                  <input
                    v-if="index === 0"
                    type="checkbox"
                    :checked="chosen.has(item.id)"
                    :aria-label="`${item.code} omzetten`"
                    @change="toggle(item.id)"
                  >
                </td>
                <td>{{ index === 0 ? item.code : '' }}</td>
                <td>{{ change.field }}</td>
                <td>{{ change.old }}</td>
                <td>{{ change.new }}</td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
      <div class="actions">
        <UiButton
          v-if="can('artikelen.volledig')"
          variant="primary"
          :busy="busy"
          :disabled="count === 0"
          @click="apply"
        >
          {{ count }} {{ count === 1 ? 'artikel' : 'artikelen' }} omzetten
        </UiButton>
      </div>
    </template>
  </UiCard>
</template>

<style scoped>
.table-scroll {
  overflow-x: auto;
}

.actions {
  margin-top: 12px;
}
</style>
