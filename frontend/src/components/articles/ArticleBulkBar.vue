<script setup lang="ts">
import { computed, ref, useTemplateRef } from 'vue'
import { useRouter } from 'vue-router'

import { type ArticleSummary, type Catalogue } from '@/api/articles'
import { rememberBookSelection } from '@/api/stockBooking'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'

import ArticleBulkEdit from './ArticleBulkEdit.vue'
import ArticleBulkLabels from './ArticleBulkLabels.vue'
import ArticleGroupsMergeDialog from './ArticleGroupsMergeDialog.vue'
import ArticleToGroupDialog from './ArticleToGroupDialog.vue'
import { can } from '@/session'

/**
 * Balk boven de artikellijst voor de gekozen rijen (TAK-0009, TAK-0014, TAK-0051): "Bulk bewerken" (prijzen, aanbieding,
 * merk, categorie, eenheid, voorraadstatus, afbeelding, archief en levering door leverancier in één dialoog met
 * controle), "Etiketten printen", "Voorraad boeken" (TAK-0322: de gekozen artikelen op de pagina Voorraad boeken), "Onder hoofdproduct zetten", "Groepen samenvoegen" (TAK-0194: twee of meer hoofdproducten
 * worden één) en "Selectie wissen". Een artikelgroep telt niet als artikel in de teller.
 */
const props = defineProps<{ selected: readonly Pick<ArticleSummary, 'id' | 'code' | 'name' | 'sale_price_cents' | 'is_group' | 'group_id'>[]; catalogue: Catalogue | null }>()
const emit = defineEmits<{ done: []; clear: [] }>()

const router = useRouter()
const editOpen = ref(false)
const labelsOpen = ref(false)
const groupOpen = ref(false)
const groupsOpen = ref(false)
const editDialog = useTemplateRef<{ reset: () => void }>('editDialog')
const message = ref<string | null>(null)

const articleCount = computed(() => props.selected.filter((row) => !row.is_group).length)
const groupCount = computed(() => props.selected.length - articleCount.value)
const ids = computed(() => props.selected.map((row) => row.id))
const looseRows = computed(() => props.selected.filter((row) => !row.is_group))
const groupRows = computed(() => props.selected.filter((row) => row.is_group))
const labelIds = computed(() => props.selected.filter((row) => !row.is_group).map((row) => row.id))

/** "Voorraad boeken": the page lists exactly the ticked articles (groups are left out; their sub-articles are not ticked). */
function bookStock(): void {
  rememberBookSelection(labelIds.value)
  void router.push({ name: 'stock-booking' })
}

function openEdit(): void {
  editDialog.value?.reset()
  message.value = null
  editOpen.value = true
}

function groupDone(text: string): void {
  message.value = text
  emit('done')
  emit('clear')
}

function editDone(text: string): void {
  message.value = text
  emit('done')
}
</script>

<template>
  <div
    v-if="selected.length > 0"
    class="article-bulk"
  >
    <span>
      {{ articleCount }} {{ articleCount === 1 ? 'artikel' : 'artikelen' }} gekozen<template v-if="groupCount > 0"> (+ {{ groupCount }} {{ groupCount === 1 ? 'artikelgroep' : 'artikelgroepen' }})</template>
    </span>
    <UiButton
      v-if="can('artikelen.volledig')"
      variant="primary"
      @click="openEdit"
    >
      Bulk bewerken
    </UiButton>
    <UiButton
      :disabled="labelIds.length === 0"
      @click="labelsOpen = true"
    >
      Etiketten printen
    </UiButton>
    <UiButton
      v-if="can('voorraad.bewerken')"
      :disabled="labelIds.length === 0"
      data-test="bulk-book-stock"
      @click="bookStock"
    >
      Voorraad boeken
    </UiButton>
    <UiButton
      v-if="can('artikelen.bewerken')"
      :disabled="looseRows.length === 0"
      @click="groupOpen = true"
    >
      Onder hoofdproduct zetten
    </UiButton>
    <UiButton
      v-if="can('artikelen.volledig')"
      :disabled="groupRows.length < 2"
      title="Kies minstens twee hoofdproducten in de lijst"
      @click="groupsOpen = true"
    >
      Groepen samenvoegen
    </UiButton>
    <UiButton @click="emit('clear')">
      Selectie wissen
    </UiButton>
  </div>
  <UiAlert
    v-if="message"
    tone="success"
  >
    {{ message }}
  </UiAlert>
  <ArticleBulkEdit
    ref="editDialog"
    v-model:open="editOpen"
    :ids="ids"
    :catalogue="catalogue"
    @done="editDone"
    @partial="emit('done')"
  />
  <ArticleToGroupDialog
    v-model:open="groupOpen"
    :articles="looseRows"
    @done="groupDone"
  />
  <ArticleGroupsMergeDialog
    v-model:open="groupsOpen"
    :groups="groupRows"
    @done="groupDone"
  />
  <ArticleBulkLabels
    v-model:open="labelsOpen"
    :ids="labelIds"
  />
</template>

<style scoped>
.article-bulk {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
  margin: 12px 0;
}
</style>
