<script setup lang="ts">
import UiFoldCard from '@/components/ui/UiFoldCard.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useWorkOrderEditorContext } from './useWorkOrderEditor'

/** Block Voorraad of the work order: what is reserved and what the nacalculatie booked off (ADR 0170). */
const { chooseSubItem, notInStock, stockColumns, stockPage, stockPageSize, stockRows, stockShown, stockSort, stockState, stockSummary, workOrder } = useWorkOrderEditorContext()
</script>

<template>
  <UiFoldCard
    v-if="stockRows.length > 0 || notInStock.length > 0 || chooseSubItem.length > 0"
    part="voorraad"
    title="Voorraad"
    :summary="stockRows.length > 0 ? stockSummary : 'Niets te reserveren'"
    right="werkorders.bewerken"
  >
    <p class="wo-lead">
      {{ stockSummary }}. {{ workOrder?.costing_final ? 'De nacalculatie heeft het werkelijke materiaal afgeboekt.' : 'Afboeken gebeurt bij de nacalculatie.' }}
    </p>
    <UiTable
      v-if="stockRows.length > 0"
      v-model:sort="stockSort"
      :columns="stockColumns"
      :rows="stockShown"
      :row-key="(row) => row.article_id"
      caption="Voorraad bij deze werkorder"
    >
      <template #cell-article="{ row }">
        <span class="wo-name">{{ row.code }}</span>
        <span class="wo-sub">{{ row.name }}</span>
      </template>
      <template #cell-planned="{ row }">
        {{ row.planned }} {{ row.unit }}
      </template>
      <template #cell-state="{ row }">
        <UiPill :tone="stockState(row).tone">
          {{ stockState(row).label }}
        </UiPill>
      </template>
      <template #cell-free="{ row }">
        {{ row.on_hand }}
        <span class="wo-sub">vrij {{ row.free }}</span>
      </template>
    </UiTable>
    <UiPager
      v-if="stockRows.length > 0"
      v-model:page="stockPage"
      v-model:page-size="stockPageSize"
      :total="stockRows.length"
    />
    <template
      v-for="group in [
        { key: 'not-in-stock', title: 'Niet op voorraad', lines: notInStock, hint: 'Geen voorraadartikel: hiervoor wordt niets gereserveerd.' },
        { key: 'choose-sub-item', title: 'Maat kiezen', lines: chooseSubItem, hint: 'Artikelgroep: kies eerst het subartikel, tot dan wordt niets gereserveerd.' },
      ]"
      :key="group.key"
    >
      <div
        v-if="group.lines.length > 0"
        :data-testid="`stock-${group.key}`"
      >
        <p class="wo-lead">
          <strong>{{ group.title }}</strong> · {{ group.hint }}
        </p>
        <ul class="wo-unreserved">
          <li
            v-for="(line, index) in group.lines"
            :key="`${line.code}-${String(index)}`"
          >
            <span class="wo-name">{{ line.code }}</span>
            <span class="wo-sub">{{ line.description }}</span>
            {{ line.quantity }} {{ line.unit }}
          </li>
        </ul>
      </div>
    </template>
  </UiFoldCard>
</template>
