<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import NavIcon from '@/components/NavIcon.vue'
import { can, moduleOn, session } from '@/session'

import { screensFor, type PwaScreen } from './pwa-screens'

/*
 * The ☰ menu of the mobile app (Melding: TAK-0036): only the screens of the app itself, grouped as Inkoop and
 * Magazijn, with the drawer classes of /app-shell.css. No pc screens: in the app the user does the app's work only.
 */
defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: [] }>()

const LOGO = '/app/logo-white.png'

/** Recomputed when the session changes, so another user never sees the previous user's entries. */
const screens = computed<PwaScreen[]>(() => (session.user === null ? [] : screensFor(can, moduleOn)))
const loose = computed(() => screens.value.filter((screen) => screen.group === null))
const groups = computed(() => {
  const titles = [...new Set(screens.value.map((screen) => screen.group).filter((group) => group !== null))]
  return titles.map((title) => ({ title, items: screens.value.filter((screen) => screen.group === title) }))
})
</script>

<template>
  <nav
    id="app-sidebar"
    class="at-nav"
    :class="{ open }"
    aria-label="Hoofdmenu"
  >
    <div class="at-nav-head">
      <RouterLink
        class="at-nav-brand"
        to="/"
        title="Start"
        @click="emit('close')"
      >
        <img
          class="at-nav-logo"
          :src="LOGO"
          alt="AquaTech Service"
        >
      </RouterLink>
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
    <div class="at-nav-list at-nav-top">
      <RouterLink
        v-for="item in loose"
        :key="item.to"
        :to="item.to"
        class="at-nav-item"
        :title="item.label"
        @click="emit('close')"
      >
        <span class="at-nav-ico"><NavIcon :name="item.icon" /></span>
        <span class="at-nav-label">{{ item.label }}</span>
      </RouterLink>
    </div>
    <div
      v-for="group in groups"
      :key="group.title"
      class="at-nav-list"
    >
      <div class="at-nav-subhead">
        {{ group.title }}
      </div>
      <RouterLink
        v-for="item in group.items"
        :key="item.to"
        :to="item.to"
        class="at-nav-item"
        :title="item.label"
        @click="emit('close')"
      >
        <span class="at-nav-ico"><NavIcon :name="item.icon" /></span>
        <span class="at-nav-label">{{ item.label }}</span>
      </RouterLink>
    </div>
  </nav>
  <div
    class="at-nav-backdrop"
    @click="emit('close')"
  />
</template>
