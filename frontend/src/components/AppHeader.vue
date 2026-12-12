<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { useSubmit } from '@/composables/useSubmit'
import { blocksOf, navigation, visibleNavigation, type NavBlock, type NavItem } from '@/navigation'
import { can, session, signOut } from '@/session'

const router = useRouter()
const route = useRoute()

/** On a narrow screen the sidebar is a drawer; it closes again after every navigation. */
const menuOpen = ref(false)
watch(
  () => route.fullPath,
  () => {
    menuOpen.value = false
  },
)

const { busy, error, run } = useSubmit()

/** Recomputed when the session changes, so another user never sees the previous user's entries. */
const groups = computed(() => (session.user === null ? [] : visibleNavigation(navigation, can)))

/** Whether this entry points at the page that is open now. */
function isCurrent(item: NavItem): boolean {
  return router.resolve(item.to).path === route.path
}

/** A sub-heading is open while it holds the current page; otherwise it stays as the user left it. */
function holdsCurrent(block: NavBlock): boolean {
  return block.items.some(isCurrent)
}

/** The badge of an entry, 0 when it has none. */
function countOf(item: NavItem): number {
  return item.count === undefined ? 0 : (session.user?.[item.count] ?? 0)
}

/** Only leaves the page once the server ended the session; otherwise says so (no false sense of safety). */
async function onSignOut(): Promise<void> {
  const ok = await run(() => signOut())
  if (ok) await router.replace({ name: 'login' })
}
</script>

<template>
  <header class="topbar">
    <button
      v-if="session.user"
      class="menu-toggle"
      type="button"
      aria-controls="app-sidebar"
      :aria-expanded="menuOpen"
      @click="menuOpen = !menuOpen"
    >
      Menu
    </button>
    <span class="brand">AquaTech Hub</span>
    <button
      v-if="session.user"
      class="sign-out"
      type="button"
      :disabled="busy"
      @click="onSignOut"
    >
      Uitloggen
    </button>
  </header>
  <p
    v-if="error"
    class="form-error sign-out-error"
    role="alert"
  >
    Uitloggen mislukt: {{ error }}
  </p>
  <nav
    v-if="session.user"
    id="app-sidebar"
    class="sidebar"
    :class="{ open: menuOpen }"
    aria-label="Hoofdmenu"
  >
    <section
      v-for="group in groups"
      :key="group.title ?? 'top'"
      class="group"
    >
      <h2
        v-if="group.title"
        class="group-title"
      >
        {{ group.title }}
      </h2>
      <template
        v-for="block in blocksOf(group.items)"
        :key="block.section ?? block.items[0]?.label"
      >
        <details
          v-if="block.section"
          class="section"
          :open="holdsCurrent(block)"
        >
          <summary class="section-title">
            {{ block.section }}
          </summary>
          <ul>
            <li
              v-for="item in block.items"
              :key="item.label"
            >
              <RouterLink
                :to="item.to"
                class="nav-link"
              >
                {{ item.label }}
                <span
                  v-if="countOf(item) > 0"
                  class="count"
                >{{ countOf(item) }}<span class="hidden-label"> nieuw</span></span>
              </RouterLink>
            </li>
          </ul>
        </details>
        <ul v-else>
          <li
            v-for="item in block.items"
            :key="item.label"
          >
            <RouterLink
              :to="item.to"
              class="nav-link"
            >
              {{ item.label }}
              <span
                v-if="countOf(item) > 0"
                class="count"
              >{{ countOf(item) }}<span class="hidden-label"> nieuw</span></span>
            </RouterLink>
          </li>
        </ul>
      </template>
    </section>
  </nav>
  <button
    v-if="session.user && menuOpen"
    class="backdrop"
    type="button"
    aria-label="Menu sluiten"
    @click="menuOpen = false"
  />
</template>

<style scoped>
.topbar {
  position: sticky;
  top: 0;
  z-index: 30;
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: var(--topbar-height);
  padding: 0 var(--space-page);
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
}

.brand {
  flex: 1 1 auto;
  font-weight: 700;
  font-size: 1.125rem;
}

.menu-toggle,
.sign-out {
  min-height: var(--target-min);
  padding: 0 14px;
  border: 1px solid var(--color-inverse-border);
  border-radius: var(--radius-sm);
  background: none;
  color: inherit;
  font: inherit;
  font-weight: 600;
  cursor: pointer;
}

.menu-toggle:focus-visible,
.sign-out:focus-visible,
.nav-link:focus-visible {
  outline-color: var(--color-inverse-text);
}

.sign-out-error {
  margin: 0;
  padding: 8px var(--space-page);
}

.sidebar {
  position: fixed;
  top: var(--topbar-height);
  bottom: 0;
  left: 0;
  z-index: 20;
  width: var(--sidebar-width);
  padding: 12px 10px 24px;
  overflow-y: auto;
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
  border-top: 1px solid var(--color-inverse-border);
}

.group + .group {
  margin-top: 12px;
  padding-top: 12px;
  border-top: 1px solid var(--color-inverse-border);
}

.group-title {
  margin: 0 0 4px;
  padding: 0 10px;
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--color-inverse-muted);
}

ul {
  display: flex;
  flex-direction: column;
  gap: 2px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.nav-link {
  display: flex;
  align-items: center;
  min-height: var(--target-min);
  padding: 0 10px;
  border-radius: var(--radius-sm);
  color: inherit;
  text-decoration: none;
}

.nav-link:hover {
  background: var(--color-inverse-hover);
}

.nav-link.router-link-exact-active {
  background: var(--color-inverse-active);
  font-weight: 600;
}

.section {
  margin-top: 4px;
}

.section-title {
  display: flex;
  align-items: center;
  min-height: var(--target-min);
  padding: 0 10px;
  border-radius: var(--radius-sm);
  font-size: 0.875rem;
  font-weight: 600;
  color: var(--color-inverse-muted);
  cursor: pointer;
  list-style: none;
}

.section-title::-webkit-details-marker {
  display: none;
}

.section-title::after {
  content: '';
  width: 7px;
  height: 7px;
  margin-left: auto;
  border-right: 2px solid currentcolor;
  border-bottom: 2px solid currentcolor;
  transform: rotate(-45deg);
  transition: transform 0.15s;
}

.section[open] > .section-title::after {
  transform: rotate(45deg);
}

.section-title:hover {
  background: var(--color-inverse-hover);
}

.section-title:focus-visible {
  outline-color: var(--color-inverse-text);
}

.section .nav-link {
  padding-left: 22px;
}

.count {
  margin-left: auto;
  min-width: 22px;
  padding: 1px 7px;
  border-radius: var(--radius-pill);
  background: var(--at-green);
  color: var(--color-inverse-text);
  font-size: 0.75rem;
  font-weight: 700;
  text-align: center;
}

.hidden-label {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
  white-space: nowrap;
}

.backdrop {
  display: none;
}

@media (min-width: 901px) {
  .menu-toggle {
    display: none;
  }
}

@media (max-width: 900px) {
  .sidebar {
    width: min(var(--sidebar-width), 85vw);
    transform: translateX(-100%);
    visibility: hidden;
  }

  .sidebar.open {
    transform: none;
    visibility: visible;
  }

  .backdrop {
    display: block;
    position: fixed;
    inset: var(--topbar-height) 0 0 0;
    z-index: 10;
    border: 0;
    background: var(--color-backdrop);
  }
}
</style>
