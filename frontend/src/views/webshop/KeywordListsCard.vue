<script setup lang="ts">
import { computed, ref } from 'vue'

import { fetchKeywordLists, moveKeywordLists, type KeywordPreview } from '@/api/webshop-settings'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Beheer > Webshop > Zoekmachines: moves keyword lists that were typed in the description for search engines to the field
 * Zoekwoorden of the article (TAK-0039). First a preview of every article that would change; only then the move.
 */

const preview = ref<KeywordPreview | null>(null)
const notice = ref<string | null>(null)
const loading = useSubmit()
const moving = useSubmit()

async function load(): Promise<void> {
  notice.value = null
  await loading.run(async () => {
    preview.value = await fetchKeywordLists()
  })
}

async function move(): Promise<void> {
  if (preview.value === null || preview.value.items.length === 0) return
  const ids = preview.value.items.map((item) => item.article_id)
  await moving.run(async () => {
    const changed = await moveKeywordLists(ids)
    notice.value = `${String(changed)} ${changed === 1 ? 'artikel is' : 'artikelen zijn'} omgezet.`
    preview.value = await fetchKeywordLists()
  })
}

const failure = computed(() => loading.error.value ?? moving.error.value)
</script>

<template>
  <UiCard title="Zoekwoordenlijsten omzetten">
    <p class="muted">
      Staat bij een artikel in de omschrijving voor zoekmachines een lijst met zoekwoorden (kommagescheiden, geen zin)? Die kun je hier naar het veld Zoekwoorden verplaatsen. Zinnen blijven staan. Eerst zie je wat er verandert.
    </p>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="failure"
      tone="error"
    >
      {{ failure }}
    </UiAlert>
    <div class="actions">
      <UiButton
        :busy="loading.busy.value"
        @click="load"
      >
        Voorvertoning tonen
      </UiButton>
    </div>
    <template v-if="preview !== null">
      <p v-if="preview.total === 0">
        Geen kommalijsten gevonden.
      </p>
      <template v-else>
        <p>
          {{ preview.total }} {{ preview.total === 1 ? 'artikel' : 'artikelen' }} met een kommalijst<span v-if="preview.shown < preview.total"> (de eerste {{ preview.shown }} staan hieronder; daarna kun je opnieuw omzetten)</span>.
        </p>
        <div class="scroll">
          <table class="grid">
            <thead>
              <tr>
                <th>Artikel</th>
                <th>Omschrijving nu</th>
                <th>Zoekwoorden straks</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="item in preview.items"
                :key="item.article_id"
              >
                <td>{{ item.code }} {{ item.name }}</td>
                <td>{{ item.seo_description }}</td>
                <td>{{ item.keywords_after }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="actions">
          <UiButton
            variant="primary"
            :busy="moving.busy.value"
            @click="move"
          >
            {{ preview.shown }} {{ preview.shown === 1 ? 'artikel' : 'artikelen' }} omzetten
          </UiButton>
        </div>
      </template>
    </template>
  </UiCard>
</template>

<style scoped>
.muted {
  color: var(--color-text-muted);
}

.actions {
  display: flex;
  justify-content: flex-start;
  margin-block: 12px;
}

.scroll {
  overflow-x: auto;
}
</style>
