<script setup lang="ts">
import { computed, ref } from 'vue'

import NavIcon from '@/components/NavIcon.vue'
import { blocksOf, navigation, visibleNavigation, type NavGroup, type NavItem } from '@/navigation'
import { can, moduleOn, session } from '@/session'

import { hrefOf } from './menu-links'

/*
 * The ☰ menu of the mobile app (Melding: TAK-0036): exactly the menu of the pc (same groups, names and order, from
 * navigation.ts) with the same classes of /app-shell.css, plus the screens meant for the phone that the pc menu leaves
 * out (Magazijn, Melding: TAK-0132). Every entry opens the screen of the app itself.
 */
defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: [] }>()

const LOGO = '/app/logo-white.png'

/** Recomputed when the session changes, so another user never sees the previous user's entries. */
const groups = computed<NavGroup[]>(() => (session.user === null ? [] : visibleNavigation(navigation, can, moduleOn, 'phone')))
const topGroups = computed(() => groups.value.filter((group) => group.place === 'top'))
const singleGroups = computed(() => groups.value.filter((group) => group.place === 'single'))
const footerGroups = computed(() => groups.value.filter((group) => group.place === 'footer'))
const sections = computed(() => groups.value.filter((group) => group.place === undefined))

/** Only one group is open at a time, as on the pc. */
const openGroup = ref<string | null>(null)

/** Opens or closes a group. */
function toggleGroup(group: NavGroup): void {
  const title = group.title ?? ''
  openGroup.value = openGroup.value === title ? null : title
}

/** The link of an entry; an entry without a known screen links to the overview. */
function linkOf(item: NavItem): string {
  return hrefOf(item) ?? '/app/'
}

/** The badge of an entry, 0 when it has none. */
function countOf(item: NavItem): number {
  return item.count === undefined ? 0 : (session.user?.[item.count] ?? 0)
}
</script>

<template>
  <nav
    id="app-sidebar"
    class="at-nav"
    :class="{ open }"
    aria-label="Hoofdmenu"
  >
    <div class="at-nav-head">
      <a
        class="at-nav-brand"
        href="/pwa/"
        title="Start"
      >
        <img
          class="at-nav-logo"
          :src="LOGO"
          alt="AquaTech Service"
        >
      </a>
      <button
        type="button"
        class="at-nav-close"
        aria-label="Menu sluiten"
        title="Menu sluiten"
        @click="emit('close')"
      >
        ✕
      </button>
    </div>
    <div
      v-for="group in topGroups"
      :key="group.place"
      class="at-nav-list at-nav-top"
    >
      <a
        v-for="item in group.items"
        :key="item.label"
        :href="linkOf(item)"
        class="at-nav-item"
        :title="item.label"
      >
        <span class="at-nav-ico"><NavIcon :name="item.icon" /><span
          v-if="countOf(item) > 0"
          class="news-count"
        >{{ countOf(item) }}<span class="hidden-label"> nieuw</span></span></span>
        <span class="at-nav-label">{{ item.label }}</span>
      </a>
    </div>
    <div
      v-for="group in sections"
      :key="group.title ?? ''"
      class="at-nav-list"
    >
      <div
        class="at-nav-sec"
        :class="{ open: openGroup === group.title }"
      >
        <button
          type="button"
          class="at-nav-sec-head"
          :aria-expanded="openGroup === group.title"
          @click="toggleGroup(group)"
        >
          <span class="at-nav-ico"><NavIcon :name="group.icon" /></span>
          <span class="at-nav-label">{{ group.title }}</span>
          <svg
            class="ico at-nav-chevron"
            viewBox="0 0 24 24"
            aria-hidden="true"
            data-layout-ignore
          >
            <path d="m6 9 6 6 6-6" />
          </svg>
        </button>
        <div class="at-nav-list at-nav-sec-body">
          <template
            v-for="block in blocksOf(group.items)"
            :key="block.section ?? block.items[0]?.label"
          >
            <div
              v-if="block.section"
              class="at-nav-subhead"
            >
              {{ block.section }}
            </div>
            <a
              v-for="item in block.items"
              :key="item.label"
              :href="linkOf(item)"
              class="at-nav-item"
              :title="item.label"
            >
              <span class="at-nav-ico"><NavIcon :name="item.icon" /></span>
              <span class="at-nav-label">{{ item.label }}</span>
            </a>
          </template>
        </div>
      </div>
    </div>
    <div
      v-for="group in singleGroups"
      :key="group.place"
      class="at-nav-list at-nav-single"
    >
      <a
        v-for="item in group.items"
        :key="item.label"
        :href="linkOf(item)"
        class="at-nav-item"
        :title="item.label"
      >
        <span class="at-nav-ico"><NavIcon :name="item.icon" /></span>
        <span class="at-nav-label">{{ item.label }}</span>
      </a>
    </div>
    <div class="at-nav-list at-nav-foot">
      <template
        v-for="group in footerGroups"
        :key="group.place"
      >
        <a
          v-for="item in group.items"
          :key="item.label"
          :href="linkOf(item)"
          class="at-nav-item"
          :title="item.label"
        >
          <span class="at-nav-ico"><NavIcon :name="item.icon" /></span>
          <span class="at-nav-label">{{ item.label }}</span>
        </a>
      </template>
    </div>
  </nav>
  <div
    class="at-nav-backdrop"
    @click="emit('close')"
  />
</template>
