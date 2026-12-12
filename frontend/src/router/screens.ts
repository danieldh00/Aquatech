import type { Component } from 'vue'

import { statusPreload } from '@/api/status'

/**
 * Every screen of the app: its code (always lazy, ADR 0014) and optionally the data it needs first.
 * The router starts both at the same time as the session check, so a first visit costs at most three
 * network rounds: the page, the main bundle, then session + screen code + screen data together.
 */
export interface Screen {
  load: () => Promise<{ default: Component }>
  /** Starts loading the screen's first data. Only called for a signed-in route (never on public screens). */
  warm?: () => void
}

// The Beheer screens warm their data through a dynamic import, so the team API client stays out of the main bundle;
// it travels in parallel with the screen's own chunk.
export const screens = {
  home: { load: () => import('../views/HomeView.vue'), warm: statusPreload.warm },
  login: { load: () => import('../views/LoginView.vue') },
  security: { load: () => import('../views/SecurityView.vue') },
  users: { load: () => import('../views/GebruikersView.vue'), warm: () => void import('@/api/team').then((team) => { team.usersPreload.warm() }) },
  roles: { load: () => import('../views/RollenView.vue'), warm: () => void import('@/api/team').then((team) => { team.rolesPreload.warm() }) },
  customers: { load: () => import('../views/klanten/KlantenView.vue'), warm: () => void import('@/api/klanten').then((klanten) => { klanten.customersPreload.warm() }) },
  customerImport: { load: () => import('../views/klanten/KlantenImportView.vue') },
  customer: { load: () => import('../views/klanten/KlantView.vue') },
  debtors: { load: () => import('../views/klanten/DebiteurenView.vue'), warm: () => void import('@/api/klanten').then((klanten) => { klanten.debtorsPreload.warm() }) },
  setPassword: { load: () => import('../views/WachtwoordInstellenView.vue') },
  news: { load: () => import('../views/NieuwsView.vue'), warm: () => void import('@/api/news').then((news) => { news.newsPreload.warm() }) },
  articles: { load: () => import('../views/ArtikelenView.vue'), warm: () => void import('@/api/articles').then((articles) => { articles.articlesPreload.warm() }) },
  article: { load: () => import('../views/ArtikelView.vue'), warm: () => void import('@/api/articles').then((articles) => { articles.cataloguePreload.warm() }) },
  classification: { load: () => import('../views/IndelingView.vue'), warm: () => void import('@/api/articles').then((articles) => { articles.cataloguePreload.warm() }) },
  'price-factor': { load: () => import('../views/PrijsfactorView.vue'), warm: () => void import('@/api/articles').then((articles) => { articles.priceSettingsPreload.warm() }) },
  stock: { load: () => import('../views/voorraad/VoorraadView.vue'), warm: () => void import('@/api/stock').then((stock) => { stock.stockPreload.warm() }) },
  'stock-movements': { load: () => import('../views/voorraad/MutatiesView.vue'), warm: () => void import('@/api/stock').then((stock) => { stock.movementsPreload.warm() }) },
  'stock-reservations': { load: () => import('../views/voorraad/GereserveerdView.vue'), warm: () => void import('@/api/stock').then((stock) => { stock.reservationsPreload.warm() }) },
  'stock-counts': { load: () => import('../views/voorraad/TellingenView.vue'), warm: () => void import('@/api/stock-counts').then((counts) => { counts.countsPreload.warm() }) },
  'stock-count': { load: () => import('../views/voorraad/TellingView.vue') },
  suppliers: { load: () => import('../views/LeveranciersView.vue'), warm: () => void import('@/api/suppliers').then((suppliers) => { suppliers.suppliersPreload.warm() }) },
} satisfies Record<string, Screen>

export type ScreenName = keyof typeof screens

export function isScreenName(name: unknown): name is ScreenName {
  return typeof name === 'string' && name in screens && Object.prototype.hasOwnProperty.call(screens, name)
}

/** Starts loading a screen's code and, for a private screen, its data. Errors surface when the router loads it itself. */
export function warmScreen(name: unknown, isPublic: boolean): void {
  if (!isScreenName(name)) return
  const screen: Screen = screens[name]
  screen.load().catch(() => undefined)
  if (!isPublic) screen.warm?.()
}
