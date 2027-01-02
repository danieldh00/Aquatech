<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'

import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { provideUnsavedGuard } from '@/composables/useUnsavedChanges'
import PendingWork from '@/offline/PendingWork.vue'
import { can, moduleOn, refreshSession, session, signOut } from '@/session'

import { loginAddress, pwaAccess } from './access'
import { useAppReturn } from './in-pwa'
import PwaActionBar from './PwaActionBar.vue'
import PwaInstallTip from './PwaInstallTip.vue'
import PwaTabBar from './PwaTabBar.vue'
import PwaUpdateBanner from './PwaUpdateBanner.vue'
import { keepPushInStep, pausePush } from './push'
import { updateSession } from './session-end'

/*
 * Shell of the mobile app (Melding: TAK-0036): the navy top bar (logo = start screen, an avatar with the initials opens
 * the account popup with the name and Uitloggen), the action bar with the back arrow above the bottom tab bar on every
 * screen but Start (thumb reach), the tab bar and the screen. Checks the session first: without one the sign-in of the app opens and brings the user back here.
 */
/** Fixed address in public/ (not bundled), the same logo as the app's top bar. */
const LOGO = '/app/logo-white.png'
const route = useRoute()
const router = useRouter()
/** Leaving a screen with typed input asks first (Melding: TAK-0534); the screens name their parts with `useDirtyBlock`. */
const guard = provideUnsavedGuard()
const ready = ref(false)
const failed = ref(false)
const accountOpen = ref(false)
const signingOut = ref(false)
const signOutFailed = ref(false)

const access = computed(() => pwaAccess(session.user))
const showApp = computed(() => ready.value && access.value === 'ok')

watch(() => route.fullPath, () => {
  accountOpen.value = false
})

/** The start screen is the root; every other screen shows a back arrow in the bar. */
const isStart = computed(() => route.name === 'pwa-start')

/** Initials of the signed-in user for the avatar in the bar ("Daniël den Hollander" → "DH"). */
const initials = computed(() => {
  const words = (session.user?.name ?? '').trim().split(/\s+/).filter((word) => word !== '')
  const first = words[0]?.charAt(0) ?? ''
  const last = words.length > 1 ? (words[words.length - 1]?.charAt(0) ?? '') : ''
  return (first + last).toUpperCase()
})

/** Stops the notifications on this phone, ends the session and returns to the sign-in of the app. */
async function logout(): Promise<void> {
  signOutFailed.value = false
  if (guard.dirtyLabels().length > 0) {
    // Asks about typed input like any other way out; staying means not signing out.
    await router.push('/')
    if (guard.dirtyLabels().length > 0) return
  }
  signingOut.value = true
  try {
    if (session.user) await pausePush(session.user.id)
    await signOut()
    window.location.replace(loginAddress('/pwa/'))
  } catch {
    signingOut.value = false
    signOutFailed.value = true
    accountOpen.value = false
    resumePush()
    // Without a connection turning the notifications on again fails too: then once more when it is back.
    window.addEventListener('online', resumePush, { once: true })
  }
}

/** Keeps the notifications on this phone going for the user who is signed in. */
function resumePush(): void {
  if (session.user !== null && moduleOn('pwa-push')) void keepPushInStep(session.user.id)
}

/** The fixed bar's real height (incl. the iPhone status-bar area) goes in a variable, so content never starts under it. */
let barObserver: ResizeObserver | null = null
function watchBar(): void {
  const bar = document.querySelector<HTMLElement>('.topbar')
  if (!bar) return
  const apply = (): void => {
    document.documentElement.style.setProperty('--pwa-bar-h', `${String(Math.ceil(bar.getBoundingClientRect().height))}px`)
  }
  apply()
  if (typeof ResizeObserver === 'undefined') return
  barObserver = new ResizeObserver(apply)
  barObserver.observe(bar)
}

/** Escape closes the account popup. */
function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape') accountOpen.value = false
}

/**
 * The number of aanvragen to answer is on every screen (Melding: TAK-0691), so it follows when the app comes back. Not
 * while something typed is unsaved: with an ended session this opens the sign-in and the text would be gone.
 */
useAppReturn(() => {
  if (can('mobiel.klanten') && guard.dirtyLabels().length === 0) void updateSession()
})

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
  if (access.value === 'ok') resumePush()
}

onMounted(() => {
  document.addEventListener('keydown', onKeydown)
  watchBar()
  void load()
})
onBeforeUnmount(() => {
  barObserver?.disconnect()
  document.removeEventListener('keydown', onKeydown)
  window.removeEventListener('online', resumePush)
})
</script>

<template>
  <header class="topbar">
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
      <button
        v-if="session.user"
        class="pwa-user"
        type="button"
        :aria-expanded="accountOpen"
        :aria-label="`Account van ${session.user.name}`"
        :title="session.user.name"
        @click="accountOpen = !accountOpen"
      >
        <span
          class="pwa-avatar"
          aria-hidden="true"
        >{{ initials }}</span>
      </button>
    </div>
  </header>
  <div
    v-if="accountOpen"
    class="pwa-account"
  >
    <button
      class="pwa-account-backdrop"
      type="button"
      aria-label="Sluiten"
      tabindex="-1"
      @click="accountOpen = false"
    />
    <div class="pwa-account-card">
      <strong>{{ session.user?.name }}</strong>
      <RouterLink
        v-if="moduleOn('pwa-push')"
        class="pwa-account-link"
        to="/meldingen"
      >
        Meldingen
      </RouterLink>
      <UiButton
        :busy="signingOut"
        @click="logout"
      >
        Uitloggen
      </UiButton>
    </div>
  </div>
  <UnsavedChangesDialog
    :labels="guard.asking.value"
    @stay="guard.stay"
    @leave="guard.leave"
  />
  <PwaActionBar v-if="showApp && !isStart" />
  <PwaTabBar v-if="showApp" />
  <main
    class="app-main"
    :class="{ 'has-actionbar': showApp && !isStart }"
  >
    <div class="pwa-content">
      <UiAlert
        v-if="signOutFailed"
        tone="error"
      >
        Uitloggen is niet gelukt. Je bent nog ingelogd. Controleer de verbinding en probeer het opnieuw.
      </UiAlert>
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
        <PendingWork />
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

  /* Scroll and tap only: no pinch-zoom or double-tap zoom, like a native app. */
  touch-action: pan-x pan-y;
}

/* Feels like an app, not a web page: no grey flash on a tap, and the bar and menu are not selectable text. */
body.pwa {
  -webkit-tap-highlight-color: transparent;
}

body.pwa .topbar {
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

  /* The page itself never scrolls: only the screen between header and tab bar does. */
  body.pwa {
    overflow: hidden;
  }

  /*
   * The screen is its own scroller, strictly between the header and the tab bar: text never slides under either, and
   * the page behind it never moves (no bounce, no sideways drift). A long list scrolls inside (Melding: TAK-0150).
   */
  body.pwa .app-main {
    position: fixed;
    inset: var(--pwa-bar-h, calc(60px + env(safe-area-inset-top))) 0 calc(76px + env(safe-area-inset-bottom));
    display: flex;
    flex-direction: column;
    box-sizing: border-box;
    overflow: hidden auto;
    overscroll-behavior: none;
    scrollbar-width: none;
    -webkit-overflow-scrolling: touch;
  }

  /* The action bar above the tab bar is part of the bottom edge on every screen but Start. */
  body.pwa .app-main.has-actionbar {
    bottom: calc(140px + env(safe-area-inset-bottom));
  }
}
</style>

<style scoped>
.pwa-content {
  display: flex;
  flex: 1 0 auto;
  flex-direction: column;
  gap: 16px;
  max-width: 720px;
  padding: 16px var(--space-page) calc(32px + env(safe-area-inset-bottom));
}

/* One look for the title of every screen of the app. */
.pwa-content :deep(.pwa-title) {
  margin: 0;
  font-size: 22px;
  line-height: 1.25;
}

.pwa-content :deep(.pwa-muted) {
  margin: 0;
  font-size: 13px;
  color: var(--color-text-muted);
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

/* The account button: a round avatar with the initials; the popup shows the full name and Uitloggen. */
.pwa-user {
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  margin-right: -6px;
  padding: 0;
  background: none;
  border: 0;
}

.pwa-avatar {
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  font-size: 13px;
  font-weight: 700;
  letter-spacing: 0.02em;
  color: var(--at-navy);
  background: var(--color-surface);
  border-radius: 50%;
}

.topbar .brand {
  position: absolute;
  left: 50%;
  transform: translateX(-50%);
}


.pwa-account {
  position: fixed;
  inset: 0;
  z-index: 35;
}

.pwa-account-backdrop {
  position: absolute;
  inset: 0;
  background: transparent;
  border: 0;
}

.pwa-account-link {
  display: flex;
  align-items: center;
  min-height: 44px;
  color: var(--color-accent);
  font-weight: 600;
}

.pwa-account-card {
  position: absolute;
  top: calc(var(--pwa-bar-h, 60px) + 4px);

  /* Under the avatar, which sits at the left of the bar. */
  left: 12px;
  display: flex;
  flex-direction: column;
  gap: 12px;
  min-width: 200px;
  padding: 14px 16px;
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  box-shadow: 0 8px 28px var(--color-popup-shadow);
}

/*
 * Shared list rows of the app's screens (Planning, Werkbon, Klanten, Voorraad, Facturen, Notities): one tap target per
 * item, the main text left and the status right.
 */
.pwa-content :deep(.pwa-items) {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.pwa-content :deep(.pwa-item) {
  display: flex;
  gap: 12px;
  align-items: center;
  justify-content: space-between;
  width: 100%;
  min-height: 56px;
  padding: 10px 12px;
  font: inherit;
  color: inherit;
  text-align: left;
  text-decoration: none;
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: 8px;
}

.pwa-content :deep(a.pwa-item:hover),
.pwa-content :deep(a.pwa-item:focus-visible) {
  background: var(--color-popup-hover);
}

.pwa-content :deep(.pwa-item-main),
.pwa-content :deep(.pwa-item-side) {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}

.pwa-content :deep(.pwa-item-main span) {
  overflow-wrap: anywhere;
}

.pwa-content :deep(.pwa-item-side) {
  align-items: flex-end;
  flex-shrink: 0;
  text-align: right;
}

/* A section heading inside a screen (a day of the planning, Afgerond). */
.pwa-content :deep(.pwa-subtitle) {
  margin: 8px 0 0;
  font-size: 15px;
  font-weight: 700;
}

/* Fields of a form in the app stacked full width, the label above the field. */
.pwa-content :deep(.pwa-form) {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.pwa-content :deep(.pwa-row2) {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}

/* Tick boxes big enough for a thumb (WCAG 2.5.8 asks at least 24 px). */
.pwa-content :deep(input[type="checkbox"]) {
  width: 24px;
  height: 24px;
  margin: 0;
}

.pwa-retry {
  margin-left: 8px;
}
</style>
