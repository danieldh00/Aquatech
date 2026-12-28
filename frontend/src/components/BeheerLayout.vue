<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { searchBeheerMenu, visibleBeheerMenu, type BeheerItem, type BeheerScreen } from '@/beheer-menu'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { useBeheerTrail } from '@/composables/useSubmit'
import { provideUnsavedGuard } from '@/composables/useUnsavedChanges'
import { can, moduleOn } from '@/session'
import SalesTabs from '@/views/sales/SalesTabs.vue'

/*
 * Beheer like the old app (hub/frontend/beheer/indeling.js): a menu column left of the content with a search field and
 * collapsible groups, one group open at a time. On a narrow screen the column folds into one button with the open page.
 * Screens that belong together share one entry and get tabs above the content (Melding: TAK-0471). The layout asks before
 * leaving for every form in it that calls `useDirtyBlock`, so typed input does not get lost on a click on a tab.
 */
defineSlots<{ default(): unknown }>()

const route = useRoute()
const router = useRouter()
const OPEN_KEY = 'aquatech_beheer_groups'

const query = ref('')
const listOpen = ref(false)
const menu = computed(() => visibleBeheerMenu(can, moduleOn))
const shown = computed(() => searchBeheerMenu(menu.value, query.value))

const guard = provideUnsavedGuard()

/** Whether this screen is the open page. */
function isOpenScreen(item: BeheerScreen): boolean {
  try {
    const target = router.resolve(item.to)
    // The OAuth return screens (.../terug) count as their parent entry.
    return target.name === route.name || route.path === `${target.path}/terug`
  } catch {
    return false
  }
}

/** Whether this entry is the open page, or holds it as a tab. */
function isCurrent(item: BeheerItem): boolean {
  return (item.tabs ?? [item]).some(isOpenScreen)
}

const currentGroup = computed(() => menu.value.find((group) => group.items.some(isCurrent))?.title ?? null)
/** Label of the folded button on a narrow screen, like the old app: "Group: Page". */
const currentLabel = computed(() => {
  const group = menu.value.find((candidate) => candidate.items.some(isCurrent))
  const item = group?.items.find(isCurrent)
  return group && item ? `${group.title}: ${item.label}` : 'Beheer'
})

/** The tabs of the open entry; none when it has no tabs or the user may open only one of them. */
const tabs = computed(() => {
  const all = menu.value.flatMap((group) => group.items).find(isCurrent)?.tabs ?? []
  return all.length > 1 ? all.map((tab) => ({ key: tab.label, label: tab.label, to: tab.to })) : []
})
const openScreen = computed(() => menu.value.flatMap((group) => group.items.flatMap((item) => item.tabs ?? [item])).find(isOpenScreen) ?? null)
const currentEntry = computed(() => menu.value.flatMap((group) => group.items).find(isCurrent)?.label ?? 'Beheer')

/** The right to change the open screen, when that screen is one form (see `BeheerScreen.edit`). */
const editRight = computed(() => openScreen.value?.edit ?? null)

useBeheerTrail(() => {
  const group = menu.value.find((candidate) => candidate.items.some(isCurrent))
  const item = group?.items.find(isCurrent)
  return group && item ? { group: group.title, page: item.label } : null
})

/** Reads the group the user opened last; storage can be blocked. */
function remembered(): string | null {
  try {
    return localStorage.getItem(OPEN_KEY)
  } catch {
    return null
  }
}

const chosen = ref<string | null>(remembered())
const openTitle = ref<string | null>(null)
watch(
  [currentGroup, menu],
  () => {
    openTitle.value = currentGroup.value ?? chosen.value
  },
  { immediate: true },
)
watch(
  () => route.fullPath,
  () => {
    listOpen.value = false
  },
)

/** Opens or closes a group; at most one stays open. */
function toggle(title: string): void {
  openTitle.value = openTitle.value === title ? null : title
  chosen.value = openTitle.value
  try {
    localStorage.setItem(OPEN_KEY, openTitle.value ?? '')
  } catch {
    // No storage: the choice does not survive a reload.
  }
}

/** While searching every group with a hit is open. */
function isOpen(title: string): boolean {
  return query.value.trim() !== '' || openTitle.value === title
}
</script>

<template>
  <div class="beheer-layout">
    <nav
      class="beheer-nav"
      aria-label="Beheer"
    >
      <input
        v-model="query"
        type="search"
        class="input beheer-search"
        placeholder="Zoek instelling…"
        aria-label="Zoek een instelling in Beheer"
        autocomplete="off"
      >
      <button
        type="button"
        class="beheer-toggle"
        :aria-expanded="listOpen"
        @click="listOpen = !listOpen"
      >
        <span>{{ currentLabel }}</span><span aria-hidden="true">▾</span>
      </button>
      <div
        class="beheer-list"
        :class="{ open: listOpen || query.trim() !== '' }"
      >
        <div
          v-for="group in shown"
          :key="group.title"
          class="beheer-group"
        >
          <button
            type="button"
            class="beheer-group-head"
            :aria-expanded="isOpen(group.title)"
            @click="toggle(group.title)"
          >
            <span>{{ group.title }}</span>
            <svg
              class="beheer-chevron"
              :class="{ open: isOpen(group.title) }"
              viewBox="0 0 24 24"
              width="14"
              height="14"
              aria-hidden="true"
              data-layout-ignore
            >
              <path
                d="m6 9 6 6 6-6"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
              />
            </svg>
          </button>
          <div
            v-show="isOpen(group.title)"
            class="beheer-items"
          >
            <RouterLink
              v-for="item in group.items"
              :key="item.label"
              :to="item.to"
              class="beheer-item"
              :aria-current="isCurrent(item) ? 'page' : undefined"
            >
              {{ item.label }}
            </RouterLink>
          </div>
        </div>
        <p
          v-if="shown.length === 0"
          class="beheer-empty"
        >
          Geen instelling gevonden.
        </p>
      </div>
    </nav>
    <div class="beheer-content">
      <SalesTabs
        v-if="tabs.length > 0"
        class="beheer-tabs"
        :label="currentEntry"
        :current="openScreen?.label ?? ''"
        :items="tabs"
      />
      <UnsavedChangesDialog
        :labels="guard.asking.value"
        @stay="guard.stay"
        @leave="guard.leave"
      />
      <UiEditArea
        v-if="editRight !== null"
        :right="editRight"
        note
      >
        <slot />
      </UiEditArea>
      <slot v-else />
    </div>
  </div>
</template>

<style scoped>
.beheer-layout {
  display: grid;
  grid-template-columns: 250px minmax(0, 1fr);
  gap: 24px;
  align-items: start;
}
.beheer-content {
  display: flex;
  flex-direction: column;
  gap: 20px;
  min-width: 0;
}
.beheer-content .beheer-tabs {
  margin-bottom: 0;
}
.beheer-nav {
  position: sticky;
  /* Below the sticky header bar, else the search box and the top menu items slide behind it (TAK-0319). */
  top: calc(var(--topbar-height) + 12px);
  max-height: calc(100vh - var(--topbar-height) - 24px);
  overflow-y: auto;
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.beheer-search {
  width: 100%;
  min-height: 38px;
  background: var(--color-surface, #fff);
}
.beheer-toggle {
  display: none;
}
.beheer-list {
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.beheer-group-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  width: 100%;
  min-height: 31px;
  padding: 5px 10px;
  border: 0;
  background: none;
  color: var(--color-text);
  font: inherit;
  font-size: 13px;
  font-weight: 700;
  text-align: left;
  cursor: pointer;
}
.beheer-chevron {
  flex: none;
  transition: transform 0.15s;
}
.beheer-chevron.open {
  transform: rotate(180deg);
}
.beheer-items {
  display: flex;
  flex-direction: column;
  margin: 0 0 6px 14px;
  border-left: 1px solid var(--color-border);
}
.beheer-item {
  display: flex;
  align-items: center;
  min-height: 28px;
  padding: 4px 10px;
  border-left: 3px solid transparent;
  margin-left: 4px;
  font-size: 13px;
  color: var(--color-text);
  text-decoration: none;
}
.beheer-item:hover {
  background: var(--color-popup-hover);
}
.beheer-item[aria-current='page'] {
  border-left-color: var(--at-green);
  background: var(--at-green-soft);
  font-weight: 600;
}
.beheer-empty {
  margin: 8px 10px;
  color: var(--color-text-muted);
}

@media (max-width: 800px) {
  .beheer-layout {
    grid-template-columns: minmax(0, 1fr);
    gap: 16px;
  }
  .beheer-nav {
    position: static;
  }
  .beheer-toggle {
    display: flex;
    align-items: center;
    justify-content: space-between;
    min-height: 44px;
    padding: 8px 12px;
    border: 1px solid var(--color-border-strong);
    border-radius: 6px;
    background: var(--color-surface, #fff);
    color: var(--color-text);
    font: inherit;
    font-weight: 600;
    cursor: pointer;
  }
  .beheer-list {
    display: none;
  }
  .beheer-list.open {
    display: flex;
  }
  .beheer-search {
    min-height: 44px;
  }
  .beheer-item {
    min-height: 44px;
  }
}
</style>
