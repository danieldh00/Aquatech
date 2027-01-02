<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch, watchEffect, type Component } from 'vue'
import { RouterLink, useRoute, useRouter, type RouteLocationRaw } from 'vue-router'

import { crumbsFor, DETAIL_PREFIXES, type Crumb } from '@/breadcrumbs'
import { clearTasks, openTasks, refreshTasks, taskTotal } from '@/api/tasks'
import { backToList } from '@/composables/listReturn'
import { currentBeheerTrail, currentRecordLabel, useSubmit } from '@/composables/useSubmit'
import { blocksOf, forPart, navigation, partsIn, TASK_RIGHTS, visibleNavigation, zonesOf, type NavGroup, type NavItem } from '@/navigation'
import { choosePart, ofBothParts, part, PARTS } from '@/part'
import { isGuideFor } from '@/guide-screens'
import { can, moduleOn, session, signOut } from '@/session'

import NavIcon from './NavIcon.vue'
import NavLink from './NavLink.vue'
import PartSwitch from './PartSwitch.vue'
import SidebarSearch from './SidebarSearch.vue'

/*
 * Top bar and sidebar of the app, built like the old app (hub/frontend/shared/sidebar.js): logo in the sidebar,
 * accordion groups with an icon, compact links at the bottom and a collapsible rail. Classes and measures live in
 * /app-shell.css, which is also what index.html shows before this chunk is in (ADR 0014).
 */
const router = useRouter()
const route = useRoute()

/** Fixed addresses in public/ (not bundled), so the static shell in index.html shows the same picture. */
const LOGO_MARK = '/app/logo-icon.png'
const COMPACT_KEY = 'aquatech_nav_compact'
const GROUP_KEY = 'aquatech_nav_groups'

/** On a narrow screen the sidebar is a drawer; it closes again after every navigation. */
const menuOpen = ref(false)
watch(
  () => route.fullPath,
  () => {
    menuOpen.value = false
    userMenuOpen.value = false
    bellOpen.value = false
  },
)

/** Reads a remembered choice; storage can be blocked, which counts as "nothing remembered". */
function remembered(key: string): string | null {
  try {
    return localStorage.getItem(key)
  } catch {
    return null
  }
}

/** Remembers a choice for the next visit. */
function remember(key: string, value: string): void {
  try {
    localStorage.setItem(key, value)
  } catch {
    // No storage: the choice just does not survive a reload.
  }
}

const compact = ref(remembered(COMPACT_KEY) === '1')
const userMenuOpen = ref(false)
const { busy, error, run } = useSubmit()

/** The screens around signing in fill the whole window (SignInFrame). */
const ownFrame = computed(() => ['login', 'first-start', 'set-password', 'microsoft-return'].includes(String(route.name)))
const signedIn = computed(() => session.user !== null)
/** A customer (role of the kind klant) gets no sidebar, like in the old app: only the navy top bar with the title "Mijn portaal". */
const customerOnly = computed(() => session.user?.role?.kind === 'klant')
const forStaff = computed(() => signedIn.value && !customerOnly.value)
const hasSidebar = computed(() => forStaff.value && !ownFrame.value)

/** A while after signing in, so it never competes with the first screen. */
const SHOP_IMAGES_DELAY = 20_000
/** Makes missing webshop pictures behind the screens (Melding: TAK-0594); stops when the user signs out or the shell goes away. */
watch(signedIn, (now, _before, onCleanup) => {
  if (!now) return
  let gone = false
  const timer = setTimeout(() => {
    if (!can('artikelen.volledig')) return
    import('./articles/shop-image-run').then(({ makeShopImagesQuietly }) => makeShopImagesQuietly(() => gone)).catch(() => undefined)
  }, SHOP_IMAGES_DELAY)
  onCleanup(() => {
    gone = true
    clearTimeout(timer)
  })
}, { immediate: true })

// The old app marks the page with these classes on <body>; the shell stylesheet keys its layout on them.
watchEffect(() => {
  const body = document.body
  body.classList.toggle('has-nav', hasSidebar.value)
  body.classList.toggle('nav-compact', hasSidebar.value && compact.value)
  body.classList.toggle('nav-open', hasSidebar.value && menuOpen.value)
})
onBeforeUnmount(() => {
  document.body.classList.remove('has-nav', 'nav-compact', 'nav-open')
})

/** Recomputed when the session changes, so another user never sees the previous user's entries. */
const allGroups = computed<NavGroup[]>(() => (session.user === null ? [] : visibleNavigation(navigation, can)))
/** Choosing between the parts of the company only makes sense for somebody who sees something of both (Melding: TAK-0621). */
const showParts = computed(() => forStaff.value && partsIn(allGroups.value).size === PARTS.length)
// The choice of an earlier role would keep filtering the lists without a switch to change it.
watch(() => session.user !== null && !showParts.value && part.value !== '', (left) => {
  if (left) choosePart('')
}, { immediate: true })
const groups = computed(() => forPart(allGroups.value, part.value))
const topGroups = computed(() => groups.value.filter((group) => group.place === 'top'))
const zones = computed(() => zonesOf(groups.value))
const footerGroups = computed(() => groups.value.filter((group) => group.place === 'footer'))
const sections = computed(() => groups.value.filter((group) => group.place === undefined))

/** Whether this entry points at the page that is open now. */
function isCurrent(item: NavItem): boolean {
  if (item.to === undefined) return false
  try {
    const path = router.resolve(item.to).path
    return path === route.path || [...(item.under ?? []), ...(DETAIL_PREFIXES[path] ?? [])].some((prefix) => route.path === prefix || route.path.startsWith(`${prefix}/`))
  } catch {
    return false
  }
}

/** The way back to a list of the menu, with the filters it had. */
function backTo(to: RouteLocationRaw): RouteLocationRaw {
  const { name } = router.resolve(to)
  return typeof name === 'string' ? backToList(name) : to
}

/** Trail to the open screen (group > sub-heading > page > record), shown in the top bar; empty on the overview. */
const crumbs = computed<Crumb[]>(() => {
  if (customerOnly.value) return [{ label: 'Mijn portaal' }]
  if (route.name === 'guides') return [{ label: 'Handleidingen' }]
  const trail = route.path.startsWith('/beheer') ? currentBeheerTrail.value : null
  if (trail !== null) {
    return [{ label: 'Beheer', to: { name: 'plan-requests' } }, { label: trail.group }, { label: trail.page }]
  }
  // A screen of the other part keeps its trail: a link or a search can open it.
  return crumbsFor(route.path, allGroups.value, (to) => router.resolve(to).path, currentRecordLabel.value, Object.keys(route.params).length > 0, backTo)
})

/** The badge of an entry, 0 when it has none. */
function countOf(item: NavItem): number {
  return item.count === undefined ? 0 : (session.user?.[item.count] ?? 0)
}

/** News and other counts of a whole group (shown on the head while the group is closed). */
function groupCount(group: NavGroup): number {
  return group.items.reduce((sum, item) => sum + countOf(item), 0)
}

/** Whether the start page of this group is open now. */
function isStart(group: NavGroup): boolean {
  return group.to !== undefined && router.resolve(group.to).path === route.path
}

/** The group that holds the open page, or the one the user opened last. Only one group is open at a time. */
const chosenGroup = ref<string | null>(remembered(GROUP_KEY))
const activeGroup = computed(() => sections.value.find((group) => isStart(group) || group.items.some(isCurrent))?.title ?? null)
const openGroup = ref<string | null>(null)
watch(
  [activeGroup, sections],
  () => {
    openGroup.value = activeGroup.value ?? chosenGroup.value
  },
  { immediate: true },
)

/** Opens or closes a group; the choice counts on pages that belong to no group. */
function toggleGroup(group: NavGroup): void {
  const title = group.title ?? ''
  openGroup.value = openGroup.value === title ? null : title
  if (activeGroup.value === null) {
    chosenGroup.value = openGroup.value
    remember(GROUP_KEY, openGroup.value ?? '')
  }
}

/**
 * A click on a head without a start page toggles the group. With one it opens that page and the group only unfolds: a
 * second click must never hide the screens of the group (TAK-0351).
 */
function onHead(group: NavGroup): void {
  if (group.to === undefined || openGroup.value !== group.title) toggleGroup(group)
}

/** The title of a block of the sidebar. */
function zoneTitle(key: string | null): { label: string; icon?: string } {
  return PARTS.find((item) => item.key === key) ?? { label: 'Voor allebei' }
}

/** The element of a group head: a link when the group has a start page, else a button. */
function headTag(group: NavGroup): Component | string {
  return group.to === undefined ? 'button' : RouterLink
}

/** Folds the rail in or out and remembers it, like the old app. */
function toggleCompact(): void {
  compact.value = !compact.value
  remember(COMPACT_KEY, compact.value ? '1' : '0')
  window.dispatchEvent(new Event('resize'))
}

/** Escape closes the drawer and the user menu. */
function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape') {
    menuOpen.value = false
    userMenuOpen.value = false
    bellOpen.value = false
  }
}

/** A click outside the user menu closes it. */
function onDocumentClick(event: MouseEvent): void {
  if (event.target instanceof Element && event.target.closest('.user-menu') === null) userMenuOpen.value = false
  if (event.target instanceof Element && event.target.closest('.bell-menu') === null) bellOpen.value = false
}

/** The bell (open tasks) is for those who can have tasks, unless the module Openstaande taken is off. */
const showBell = computed(() => can(TASK_RIGHTS) && moduleOn('dashboard-taken'))
const bellOpen = ref(false)
const bellTotal = computed(() => taskTotal(openTasks.tasks))
const bellTitle = computed(() => (bellTotal.value > 0 ? `${String(bellTotal.value)} openstaande ${bellTotal.value === 1 ? 'taak' : 'taken'}` : 'Geen openstaande taken'))
let bellTimer: ReturnType<typeof setInterval> | undefined

/** Opens or closes the bell popup; opening reloads the list and closes the user menu. */
function toggleBell(): void {
  bellOpen.value = !bellOpen.value
  if (bellOpen.value) {
    userMenuOpen.value = false
    void refreshTasks()
  }
}

/** The link of a task: the single point itself when there is only one, else the screen of the task. */
function taskRoute(task: { count: number; route: string; items: readonly { route: string }[] }): string {
  return task.count === 1 && task.items[0] ? task.items[0].route : ofBothParts(task.route)
}

// The header stays mounted from the sign-in page on: the bell follows the user who signs in, and another user starts empty.
watch(
  () => (showBell.value ? (session.user?.id ?? null) : null),
  (userId) => {
    clearInterval(bellTimer)
    clearTasks()
    if (userId === null) return
    void refreshTasks()
    bellTimer = setInterval(() => {
      if (document.visibilityState === 'visible') void refreshTasks()
    }, 3 * 60 * 1000)
  },
  { immediate: true },
)

onMounted(() => {
  document.addEventListener('keydown', onKeydown)
  document.addEventListener('click', onDocumentClick)
})
onBeforeUnmount(() => {
  clearInterval(bellTimer)
  document.removeEventListener('keydown', onKeydown)
  document.removeEventListener('click', onDocumentClick)
})

/** First letter of the first and last word of the name ("Bea Beheer" gives "BB"). */
const initials = computed(() => {
  const words = (session.user?.name ?? '').split(/\s+/).filter((word) => word !== '')
  if (words.length === 0) return '?'
  const first = words[0]?.charAt(0) ?? ''
  const last = words.length > 1 ? (words[words.length - 1]?.charAt(0) ?? '') : ''
  return (first + last).toUpperCase()
})

/** Test environment only (Melding: TAK-0401): the button to the guides, marked with the number for the open screen. */
const guides = computed(() => session.user?.guides ?? [])
const guidesHere = computed(() => guides.value.filter((screens) => isGuideFor(screens, route.path)).length)
const guidesTitle = computed(() => (guidesHere.value > 0 ? `Handleidingen bij dit scherm: ${String(guidesHere.value)}` : 'Handleidingen'))

const roleLabel = computed(() => (session.user?.role?.name ?? '').toLowerCase())
const newsUnread = computed(() => session.user?.news_unread ?? 0)

/** Only leaves the page once the server ended the session; otherwise says so (no false sense of safety). */
async function onSignOut(): Promise<void> {
  const user = session.user
  const ok = await run(async () => {
    // The mobile app on this phone may get notifications for this user: they stop too (Melding: TAK-0531).
    if (user) await import('@/pwa/push').then(({ pausePush }) => pausePush(user.id)).catch(() => undefined)
    await signOut()
  })
  if (ok) await router.replace({ name: 'login' })
}
</script>

<template>
  <header
    v-if="!ownFrame"
    class="topbar"
    :data-part="showParts ? part || 'both' : undefined"
  >
    <button
      v-if="hasSidebar"
      class="at-nav-toggle"
      type="button"
      title="Modules"
      aria-label="Modules"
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
    <div class="brand">
      <span class="hub-logo brand-logo">AquaTech Hub</span>
      <span
        v-if="crumbs.length > 0"
        class="brand-sep"
        aria-hidden="true"
      />
      <div
        v-if="crumbs.length > 0"
        class="brand-name crumbs"
        role="navigation"
        aria-label="Kruimelpad"
      >
        <ol>
          <li
            v-for="(crumb, index) in crumbs"
            :key="index"
            :aria-current="crumb.to === undefined ? 'page' : undefined"
          >
            <RouterLink
              v-if="crumb.to !== undefined"
              :to="crumb.to"
            >
              {{ crumb.label }}
            </RouterLink>
            <template v-else>
              {{ crumb.label }}
            </template>
          </li>
        </ol>
      </div>
    </div>
    <div class="topbar-right">
      <PartSwitch v-if="showParts" />
      <span
        v-if="signedIn"
        class="account"
      >
        <RouterLink
          v-if="guides.length > 0"
          class="bell-btn"
          :to="{ name: 'guides', query: guidesHere > 0 ? { scherm: route.path } : {} }"
          :title="guidesTitle"
          :aria-label="guidesTitle"
        >
          <svg
            viewBox="0 0 24 24"
            width="18"
            height="18"
            aria-hidden="true"
            data-layout-ignore
          >
            <path
              fill="none"
              stroke="currentColor"
              stroke-width="2"
              stroke-linecap="round"
              stroke-linejoin="round"
              d="M9 9a3 3 0 1 1 4 2.8c-.7.3-1 .8-1 1.7M12 17h.01M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20z"
            />
          </svg>
          <span
            v-if="guidesHere > 0"
            class="bell-count"
          >{{ guidesHere }}</span>
        </RouterLink>
        <div
          v-if="showBell"
          class="bell-menu"
        >
          <button
            type="button"
            class="bell-btn"
            :aria-expanded="bellOpen"
            :title="bellTitle"
            :aria-label="bellTotal > 0 ? bellTitle : 'Openstaande taken'"
            @click="toggleBell"
          >
            <svg
              viewBox="0 0 24 24"
              width="18"
              height="18"
              aria-hidden="true"
              data-layout-ignore
            >
              <path
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                d="M6 9a6 6 0 0 1 12 0c0 6 2 7 2 8H4c0-1 2-2 2-8zM10 21h4"
              />
            </svg>
            <span
              v-if="bellTotal > 0"
              class="bell-count"
            >{{ bellTotal > 99 ? '99+' : bellTotal }}</span>
          </button>
          <div
            v-show="bellOpen"
            class="bell-pop"
          >
            <RouterLink
              v-for="task in openTasks.tasks"
              :key="task.key"
              :to="taskRoute(task)"
              @click="bellOpen = false"
            >
              <span>{{ task.title }}</span><span class="bell-num">{{ task.count }}</span>
            </RouterLink>
            <p
              v-if="openTasks.tasks.length === 0"
              class="bell-empty"
            >
              Niets te doen. 🎉
            </p>
          </div>
        </div>
        <div class="user-menu">
          <button
            type="button"
            class="user-btn"
            aria-haspopup="true"
            :aria-expanded="userMenuOpen"
            :title="`${session.user?.name ?? ''} · ${roleLabel}`"
            @click="userMenuOpen = !userMenuOpen"
          >
            <span
              class="avatar"
              aria-hidden="true"
            >{{ initials }}<span
              v-if="newsUnread > 0"
              class="news-dot"
            /></span>
            <span class="user-name">{{ session.user?.name }}</span>
          </button>
          <div
            class="user-pop"
            role="menu"
            :hidden="!userMenuOpen"
          >
            <div class="user-head">
              <strong>{{ session.user?.name }}</strong>
              <span>{{ roleLabel }}<template v-if="session.user?.email"> · {{ session.user.email }}</template></span>
            </div>
            <RouterLink
              role="menuitem"
              :to="{ name: 'news' }"
            >
              Nieuws <span
                v-if="newsUnread > 0"
                class="at-count"
              >{{ newsUnread }}<span class="hidden-label"> nieuw</span></span>
            </RouterLink>
            <RouterLink
              role="menuitem"
              :to="{ name: 'security' }"
            >
              Mijn profiel
            </RouterLink>
            <button
              type="button"
              role="menuitem"
              :disabled="busy"
              @click="onSignOut"
            >
              Uitloggen
            </button>
          </div>
        </div>
      </span>
    </div>
  </header>
  <p
    v-if="error"
    class="form-error sign-out-error"
    role="alert"
  >
    Uitloggen mislukt: {{ error }}
  </p>
  <nav
    v-if="hasSidebar"
    id="app-sidebar"
    class="at-nav"
    :class="{ open: menuOpen }"
    aria-label="Hoofdmenu"
  >
    <div class="at-nav-head">
      <RouterLink
        class="at-nav-brand"
        :to="{ name: 'home' }"
        title="Overzicht"
        aria-current-value="false"
      >
        <span class="hub-logo at-nav-logo">AquaTech Hub</span>
        <img
          class="at-nav-mark"
          :src="LOGO_MARK"
          alt="AquaTech Hub"
        >
      </RouterLink>
      <button
        type="button"
        class="at-nav-close"
        aria-label="Menu sluiten"
        title="Menu sluiten"
        @click="menuOpen = false"
      >
        ✕
      </button>
    </div>
    <SidebarSearch />
    <PartSwitch v-if="showParts" />

    <div
      v-for="group in topGroups"
      :key="group.place"
      class="at-nav-list at-nav-top"
    >
      <NavLink
        v-for="item in group.items"
        :key="item.label"
        :item="item"
        class="at-nav-item"
        :title="item.label"
        :aria-current="isCurrent(item) ? 'page' : undefined"
      >
        <span class="at-nav-ico"><NavIcon :name="item.icon" /><span
          v-if="countOf(item) > 0"
          class="news-count"
        >{{ countOf(item) }}<span class="hidden-label"> nieuw</span></span></span>
        <span class="at-nav-label">{{ item.label }}</span>
      </NavLink>
    </div>

    <div
      v-for="zone in zones"
      :key="zone.part ?? ''"
      class="at-nav-zone"
      :data-part="zone.part"
    >
      <div
        v-if="zone.part === 'both' ? showParts : zone.part"
        class="at-nav-zone-title"
      >
        <NavIcon
          v-if="zoneTitle(zone.part).icon"
          :name="zoneTitle(zone.part).icon"
        />
        <span class="at-nav-label">{{ zoneTitle(zone.part).label }}</span>
      </div>
      <template
        v-for="group in zone.groups"
        :key="group.title ?? ''"
      >
        <div
          v-if="group.place === 'single'"
          class="at-nav-list at-nav-single"
        >
          <NavLink
            v-for="item in group.items"
            :key="item.label"
            :item="item"
            class="at-nav-item"
            :title="item.label"
            :aria-current="isCurrent(item) ? 'page' : undefined"
          >
            <span class="at-nav-ico"><NavIcon :name="item.icon" /></span>
            <span class="at-nav-label">{{ item.label }}</span>
          </NavLink>
        </div>
        <div
          v-else
          class="at-nav-list"
        >
          <div
            class="at-nav-sec"
            :class="{ open: openGroup === group.title, 'has-active': activeGroup === group.title }"
          >
            <component
              :is="headTag(group)"
              v-bind="group.to ? { to: group.to, title: group.title } : { type: 'button' }"
              class="at-nav-sec-head"
              :aria-expanded="openGroup === group.title"
              @click="onHead(group)"
            >
              <span class="at-nav-ico"><NavIcon :name="group.icon" /></span>
              <span class="at-nav-label">{{ group.title }}</span>
              <span
                v-if="groupCount(group) > 0"
                class="at-nav-sec-count"
              >{{ groupCount(group) > 9 ? '9+' : groupCount(group) }}</span>
              <svg
                class="ico at-nav-chevron"
                viewBox="0 0 24 24"
                aria-hidden="true"
                data-layout-ignore
              >
                <path d="m6 9 6 6 6-6" />
              </svg>
            </component>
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
                <NavLink
                  v-for="item in block.items"
                  :key="item.label"
                  :item="item"
                  class="at-nav-item"
                  :title="item.label"
                  :aria-current="isCurrent(item) ? 'page' : undefined"
                >
                  <span class="at-nav-ico"><NavIcon :name="item.icon" /></span>
                  <span class="at-nav-label">{{ item.label }}</span>
                  <span
                    v-if="countOf(item) > 0"
                    class="at-count"
                  >{{ countOf(item) }}</span>
                </NavLink>
              </template>
            </div>
          </div>
        </div>
      </template>
    </div>

    <div class="at-nav-list at-nav-foot">
      <template
        v-for="group in footerGroups"
        :key="group.place"
      >
        <NavLink
          v-for="item in group.items"
          :key="item.label"
          :item="item"
          class="at-nav-item"
          :title="item.label"
          :aria-current="isCurrent(item) ? 'page' : undefined"
        >
          <span class="at-nav-ico"><NavIcon :name="item.icon" /></span>
          <span class="at-nav-label">{{ item.label }}</span>
        </NavLink>
      </template>
    </div>
    <button
      type="button"
      class="at-nav-collapse"
      title="Zijbalk in- of uitklappen"
      aria-label="Inklappen"
      @click="toggleCompact"
    >
      <span class="at-nav-ico"><svg
        class="ico"
        viewBox="0 0 24 24"
        aria-hidden="true"
        data-layout-ignore
      ><path d="m15 6-6 6 6 6" /></svg></span><span class="at-nav-label">Inklappen</span>
    </button>
  </nav>
  <div
    v-if="signedIn"
    class="at-nav-backdrop"
    @click="menuOpen = false"
  />
</template>
