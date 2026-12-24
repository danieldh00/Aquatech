<script setup lang="ts">
import { computed, ref } from 'vue'

import UiButton from '@/components/ui/UiButton.vue'
import UiFoldCard from '@/components/ui/UiFoldCard.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { postSummary, type PlannedMaterial, type WorkPost } from '@/api/workorders'
import WorkOrderArticleSearch from './WorkOrderArticleSearch.vue'
import WorkOrderNumber from './WorkOrderNumber.vue'
import { useWorkOrderEditorContext } from './useWorkOrderEditor'

/** Block Materialen of the work order: the planned material, per installation post when the quote has posts (ADR 0172). */
const { addPlannedMaterial, canPrice, canTickPost, isChangedPart, isWrongPart, materialList, pickedCount, postList, removePlannedMaterial, saving, toggleDone, workOrder } = useWorkOrderEditorContext()

/** A loose line on a work order without a quote has no price of its own yet; anything else is priced by the article, quote or order. */
function priced(material: PlannedMaterial): boolean {
  return canPrice && material.article_id === null && !material.from_order && workOrder.value?.quote_id === null
}

/** The post whose article search is open; without posts it always is. */
const adding = ref<string | null>(null)

/** The posts with their material, and first what belongs to no post (also of a post that is gone). */
const groups = computed<{ id: string; post: WorkPost | null; lines: PlannedMaterial[] }[]>(() => {
  const known = new Set(postList.value.map((post) => post.id))
  return [
    { id: '', post: null, lines: materialList.value.filter((material) => !known.has(material.post_id)) },
    ...postList.value.map((post) => ({ id: post.id, post, lines: materialList.value.filter((material) => material.post_id === post.id) })),
  ]
})

const summary = computed(() => {
  const count = materialList.value.length
  return count === 0 ? 'Geen materiaal gepland' : `${String(count)} ${count === 1 ? 'artikel' : 'artikelen'}, ${String(pickedCount.value)} verzameld`
})
</script>

<template>
  <template v-if="workOrder">
    <UiFoldCard
      part="materialen"
      :title="postList.length > 0 ? 'Materialen per post' : 'Materialen'"
      :summary="summary"
      :changed="isChangedPart('materialen') || isChangedPart('posten')"
      :error="isWrongPart('materialen')"
      right="werkorders.bewerken"
    >
      <template #actions>
        <span class="wo-sub">{{ pickedCount }} van {{ materialList.length }} verzameld</span>
      </template>
      <div
        v-for="group in groups"
        :key="group.id"
        :class="{ 'wo-post': group.post }"
      >
        <template v-if="group.post">
          <div class="wo-post__head">
            <h3>{{ group.post.name }}</h3>
            <UiPill
              v-if="group.post.kind === 'materiaal_werk' && !group.post.no_material && group.lines.length === 0"
              tone="warning"
            >
              Nog geen materiaal
            </UiPill>
          </div>
          <p
            v-if="postSummary(group.post)"
            class="wo-sub"
          >
            {{ postSummary(group.post) }}
          </p>
          <p
            v-if="group.post.note"
            class="wo-post__note"
          >
            {{ group.post.note }}
          </p>
        </template>
        <p
          v-else-if="materialList.length === 0"
          class="wo-sub"
        >
          Geen materiaal gepland.
        </p>
        <div
          v-for="material in group.lines"
          :key="material.id"
          class="wo-mat"
        >
          <input
            v-model="material.picked"
            type="checkbox"
            class="wo-tick"
            :aria-label="`Verzameld: ${material.description}`"
            :disabled="saving.busy.value || workOrder.locked"
            @change="toggleDone"
          >
          <div class="wo-step__text">
            <UiInput
              v-model="material.description"
              aria-label="Omschrijving materiaal"
              :class="{ 'wo-done': material.picked }"
            />
            <span class="wo-sub">{{ material.code }}<template v-if="material.note">{{ material.code ? ' · ' : '' }}{{ material.note }}</template></span>
            <span
              v-if="priced(material)"
              class="wo-mat__price"
            >
              €
              <WorkOrderNumber
                v-model="material.unit_price_cents"
                money
                nullable
                :aria-label="`Prijs excl. btw ${material.description}`"
                placeholder="Prijs excl. btw"
              />
            </span>
            <label
              v-if="canTickPost"
              class="wo-check"
            >
              <input
                v-model="material.prefab"
                type="checkbox"
                :aria-label="`${material.description} voorbereiden in de werkplaats`"
              >
              <span>Prefab</span>
            </label>
            <span
              v-else-if="material.prefab"
              class="wo-sub"
            >Prefab</span>
          </div>
          <WorkOrderNumber
            :model-value="material.quantity_hundredths"
            class="wo-hours"
            aria-label="Aantal"
            @update:model-value="material.quantity_hundredths = $event ?? 0"
          />
          <UiInput
            v-model="material.unit"
            class="wo-hours"
            aria-label="Eenheid"
          />
          <UiButton
            variant="ghost"
            aria-label="Materiaal verwijderen"
            @click="removePlannedMaterial(material.id)"
          >
            ×
          </UiButton>
        </div>
        <div class="wo-mat__add">
          <WorkOrderArticleSearch
            v-if="group.post === null && postList.length === 0 || adding === group.id"
            :label="group.post ? '+ Uit voorraad' : '+ Artikel'"
            hint="Wordt gereserveerd zodra je opslaat."
            :work-order-id="workOrder.id"
            @pick="addPlannedMaterial($event, group.id)"
          />
          <div class="wo-buttons">
            <UiButton
              v-if="postList.length > 0 && adding !== group.id"
              :aria-label="group.post ? `Uit voorraad bij ${group.post.name}` : undefined"
              @click="adding = group.id"
            >
              + Uit voorraad
            </UiButton>
            <UiButton
              v-if="group.post === null || adding === group.id"
              @click="addPlannedMaterial(undefined, group.id)"
            >
              + Los materiaal
            </UiButton>
          </div>
          <label
            v-if="canTickPost && group.post?.kind === 'materiaal_werk' && group.lines.length === 0"
            class="wo-check"
          >
            <input
              v-model="group.post.no_material"
              type="checkbox"
            >
            <span>Geen materiaal nodig</span>
          </label>
        </div>
      </div>
    </UiFoldCard>
  </template>
</template>
