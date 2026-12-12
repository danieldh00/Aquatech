<script setup lang="ts">
import { RouterLink, useRouter } from 'vue-router'

import { useSubmit } from '@/composables/useSubmit'
import { session, signOut } from '@/session'

/** Main navigation. Add an item here when a feature adds a top-level route. */
const items = [
  { label: 'Overzicht', to: { name: 'home' } },
  { label: 'Beveiliging', to: { name: 'security' } },
] as const

const router = useRouter()

const { busy, error, run } = useSubmit()

/** Only leaves the page once the server ended the session; otherwise says so (no false sense of safety). */
async function onSignOut(): Promise<void> {
  const ok = await run(() => signOut())
  if (ok) await router.replace({ name: 'login' })
}
</script>

<template>
  <header class="app-header">
    <span class="brand">AquaTech Hub</span>
    <nav
      v-if="session.user"
      aria-label="Hoofdmenu"
    >
      <ul>
        <li
          v-for="item in items"
          :key="item.label"
        >
          <RouterLink
            :to="item.to"
            class="nav-link"
          >
            {{ item.label }}
          </RouterLink>
        </li>
        <li>
          <button
            class="nav-link sign-out"
            type="button"
            :disabled="busy"
            @click="onSignOut"
          >
            Uitloggen
          </button>
        </li>
      </ul>
    </nav>
    <p
      v-if="error"
      class="form-error sign-out-error"
      role="alert"
    >
      Uitloggen mislukt: {{ error }}
    </p>
  </header>
</template>

<style scoped>
.app-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px 24px;
  max-width: var(--content-max);
  margin: 0 auto;
  padding: 16px var(--space-page) 0;
}

.brand {
  flex: 1 1 auto;
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
  font-weight: 700;
  font-size: 1.125rem;
}

ul {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.nav-link {
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
  padding: 0 14px;
  border-radius: var(--radius-pill);
  color: var(--color-text-muted);
  text-decoration: none;
}

.nav-link.router-link-exact-active {
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
  font-weight: 500;
}

.sign-out-error {
  flex-basis: 100%;
  margin: 0;
}

.sign-out {
  border: 0;
  background: none;
  font: inherit;
  cursor: pointer;
}
</style>
