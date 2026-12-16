<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch, watchEffect } from 'vue'
import { RouterLink, RouterView, useRoute } from 'vue-router'

import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import { refreshSession, session } from '@/session'

import { loginAddress, pwaAccess } from './access'
import PwaInstallTip from './PwaInstallTip.vue'
import PwaMenu from './PwaMenu.vue'
import PwaUpdateBanner from './PwaUpdateBanner.vue'

/*
 * Shell of the mobile app (Melding: TAK-0036): the navy top bar with the ☰ button and the logo (tap = start screen),
 * the menu of the app's own screens as a drawer and the screen. Checks the session first: without one the sign-in of the app opens and brings the user back here.
 */
/** Fixed address in public/ (not bundled), the same logo as the app's top bar. */
const LOGO = '/app/logo-white.png'
const route = useRoute()
const ready = ref(false)
const failed = ref(false)
const menuOpen = ref(false)

const access = computed(() => pwaAccess(session.user))
const showApp = computed(() => ready.value && access.value === 'ok')

watch(
  () => route.fullPath,
  () => {
    menuOpen.value = false
  },
)

// The shell stylesheet keys its layout on these classes (as in the app).
watchEffect(() => {
  document.body.classList.toggle('has-nav', showApp.value)
  document.body.classList.toggle('nav-open', showApp.value && menuOpen.value)
})

/** Escape closes the menu. */
function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape') menuOpen.value = false
}

/** Loads the session; a missing session or 2FA set-up leaves for the app's own screens. */
async function load(): Promise<void> {
  failed.value = false
  try {
    await refreshSession()
  } catch {
    failed.value = true
    return
  }
  if (access.value === 'login') {
    window.location.replace(loginAddress(window.location.pathname + window.location.search))
    return
  }
  if (access.value === 'two-factor') {
    window.location.replace('/app/beveiliging')
    return
  }
  ready.value = true
}

onMounted(() => {
  document.addEventListener('keydown', onKeydown)
  void load()
})
onBeforeUnmount(() => {
  document.removeEventListener('keydown', onKeydown)
  document.body.classList.remove('has-nav', 'nav-open')
})
</script>

<template>
  <header class="topbar">
    <button
      v-if="showApp"
      class="at-nav-toggle"
      type="button"
      title="Menu"
      aria-label="Menu"
      aria-controls="app-sidebar"
      :aria-expanded="menuOpen"
      @click="menuOpen = !menuOpen"
    >
      <svg
        class="ico"
        viewBox="0 0 24 24"
        aria-hidden="true"
        data-layout-ignore
      >
        <path d="M4 6h16M4 12h16M4 18h16" />
      </svg>
    </button>
    <RouterLink
      class="brand"
      to="/"
      title="Start"
    >
      <img
        class="brand-logo"
        :src="LOGO"
        alt="AquaTech Service"
      >
    </RouterLink>
    <div class="topbar-right">
      <span
        v-if="session.user"
        class="pwa-user"
      >{{ session.user.name }}</span>
    </div>
  </header>
  <PwaMenu
    v-if="showApp"
    :open="menuOpen"
    @close="menuOpen = false"
  />
  <main class="app-main">
    <div class="pwa-content">
      <UiAlert
        v-if="failed"
        tone="error"
      >
        De app kan de gegevens nu niet laden. Controleer de verbinding.
        <UiButton
          class="pwa-retry"
          @click="load"
        >
          Opnieuw proberen
        </UiButton>
      </UiAlert>
      <p
        v-else-if="!ready"
        aria-busy="true"
      >
        Laden…
      </p>
      <UiCard
        v-else-if="access === 'module-off'"
        title="Mobiele app staat uit"
      >
        <p>De module Mobiele app staat uit in Beheer &gt; Modules.</p>
        <a href="/app/">Naar AquaTech Hub</a>
      </UiCard>
      <UiCard
        v-else-if="access === 'no-right'"
        title="Geen toegang tot de mobiele app"
      >
        <p>Je rol heeft het recht Mobiele app niet. Vraag de beheerder om het aan te zetten in Beheer &gt; Rollen.</p>
        <a href="/app/">Naar AquaTech Hub</a>
      </UiCard>
      <template v-else>
        <PwaUpdateBanner />
        <PwaInstallTip />
        <RouterView />
      </template>
    </div>
  </main>
</template>

<style>
/*
 * The phone keeps the header in place: fixed instead of sticky, and no pull-down bounce of the whole page, so a swipe
 * down at the top no longer drags the header along (Melding: TAK-0036). `body.pwa` is set in pwa/index.html.
 */
html:has(body.pwa),
body.pwa {
  overscroll-behavior-y: none;
  overflow-x: clip;
}

/* Feels like an app, not a web page: no grey flash on a tap, and the bar and menu are not selectable text. */
body.pwa {
  -webkit-tap-highlight-color: transparent;
}

body.pwa .topbar,
body.pwa #app-sidebar {
  -webkit-user-select: none;
  user-select: none;
  -webkit-touch-callout: none;
}

@media (max-width: 899px) {
  body.pwa .topbar {
    position: fixed;
    top: 0;
    right: 0;
    left: 0;
  }

  body.pwa .app-main {
    padding-top: calc(48px + max(8px, env(safe-area-inset-top)));
  }
}
</style>

<style scoped>
.pwa-content {
  display: flex;
  flex-direction: column;
  gap: 16px;
  max-width: 720px;
  padding: 16px var(--space-page) 32px;
}

/* Tap targets on the phone: the shared buttons and fields are made for the pc and are 38 px high. */
.pwa-content :deep(.ui-button),
.pwa-content :deep(.ui-input),
.pwa-content :deep(.ui-select) {
  min-height: 44px;
}

/*
 * iOS Safari gives date and time fields a native width wider than the screen, so the whole page scrolled sideways.
 * Without the native look the field follows its width like any other field; the value stays left-aligned.
 */
.pwa-content :deep(input[type="date"]),
.pwa-content :deep(input[type="datetime-local"]),
.pwa-content :deep(input[type="time"]) {
  width: 100%;
  min-width: 0;
  max-width: 100%;
  appearance: none;
}

.pwa-content :deep(input::-webkit-date-and-time-value) {
  text-align: left;
}

.pwa-user {
  overflow: hidden;
  max-width: 40vw;
  font-size: 14px;
  color: var(--color-inverse-text);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.pwa-retry {
  margin-left: 8px;
}
</style>
