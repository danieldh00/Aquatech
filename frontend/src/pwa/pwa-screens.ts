/**
 * The screens of the mobile app (Melding: TAK-0036). The app shows only these, each at one place: the first ones
 * in the bottom bar, the rest as a tile on the start screen (Melding: TAK-0691). Nothing links to the pc screens of /app/ (the owner's
 * wish: in the app only the things of the app). Each screen shows only when the user's role and the modules allow it.
 */
export interface PwaScreen {
  readonly label: string
  /** Short line on the tile of the start screen. */
  readonly hint: string
  /** Path inside the app (router base /pwa/). */
  readonly to: string
  readonly icon: string
  readonly group: 'Werk' | 'Verkoop' | 'Inkoop' | 'Magazijn' | null
  readonly right: string | null
  readonly modules: readonly string[]
}

export const PWA_SCREENS: readonly PwaScreen[] = [
  { label: 'Start', hint: '', to: '/', icon: 'home', group: null, right: null, modules: [] },
  // No switch per screen: the right of the role and the module a screen works on decide (Melding: TAK-0470).
  { label: 'Planning', hint: 'Dag en week', to: '/planning', icon: 'calendar', group: 'Werk', right: 'mobiel.planning', modules: ['planning', 'werkorders'] },
  { label: 'Werkbon', hint: 'Afmelden', to: '/werkbonnen', icon: 'clipboard', group: 'Werk', right: 'mobiel.werkorders', modules: ['werkorders'] },
  { label: 'Klanten', hint: 'Opzoeken en bellen', to: '/klanten', icon: 'user', group: 'Verkoop', right: 'mobiel.klanten', modules: [] },
  // The same right as Klanten: on the pc the aanvragen follow that domain too (ADR 0191).
  { label: 'Aanvragen', hint: 'Lezen en beantwoorden', to: '/aanvragen', icon: 'mail', group: 'Verkoop', right: 'mobiel.klanten', modules: [] },
  { label: 'Voorraad', hint: 'Scan of zoek', to: '/voorraad', icon: 'tag', group: 'Magazijn', right: 'mobiel.artikelen', modules: ['voorraad'] },
  { label: 'Offerte', hint: 'Snel een concept', to: '/offerte', icon: 'quote', group: 'Verkoop', right: 'mobiel.offertes+offertes.bewerken', modules: ['offertes'] },
  { label: 'Facturen', hint: 'Openstaand', to: '/facturen', icon: 'invoice', group: 'Verkoop', right: 'mobiel.facturen', modules: ['facturen'] },
  { label: 'Cijfers website', hint: 'Bezoek en Google', to: '/websitecijfers', icon: 'chart', group: 'Verkoop', right: 'mobiel.rapportages', modules: [] },
  { label: 'Gesprek vastleggen', hint: 'WhatsApp of plakken', to: '/gesprek', icon: 'handshake', group: 'Inkoop', right: 'mobiel.inkoop+inkoop.bewerken', modules: ['voorraad'] },
  { label: 'Inkooporders', hint: 'Status en datums', to: '/inkooporders', icon: 'truck', group: 'Inkoop', right: 'mobiel.inkoop', modules: ['voorraad'] },
  { label: 'Picken', hint: 'Orders verzamelen', to: '/picken', icon: 'box', group: 'Magazijn', right: 'mobiel.magazijn', modules: ['orderpick'] },
  { label: 'Ontvangen', hint: 'Scannen', to: '/ontvangst', icon: 'clipboard', group: 'Magazijn', right: 'voorraad.bewerken+mobiel.magazijn|mobiel.voorraad', modules: ['orderpick', 'ontvangst'] },
  { label: 'Tellen', hint: 'Voorraadtelling', to: '/tellen', icon: 'table', group: 'Magazijn', right: 'mobiel.magazijn|mobiel.voorraad', modules: ['orderpick', 'voorraadtelling'] },
  // Last: everyone with the app has it, and the bottom bar has room for only a few of the screens.
  { label: 'Notities', hint: 'Taken en notities', to: '/notities', icon: 'news', group: 'Werk', right: 'mobiel.app', modules: [] },
]

/** The screens this user may open: the right of the role (none for Start) and every module of the screen switched on. */
export function screensFor(can: (right: string) => boolean, isOn: (module: string) => boolean): PwaScreen[] {
  return PWA_SCREENS.filter((screen) => (screen.right === null || can(screen.right)) && screen.modules.every(isOn))
}

/** Places in the bottom bar, Start included. */
const BAR_PLACES = 4
/** An action, not a place to go back to: always a tile. */
const TILE_ONLY = '/gesprek'

/** Divides the user's screens over the bottom bar and the tiles of the start screen; each screen is in exactly one of them. */
export function placeScreens(screens: readonly PwaScreen[]): { bar: PwaScreen[]; tiles: PwaScreen[] } {
  const bar = screens.filter((screen) => screen.to !== TILE_ONLY).slice(0, BAR_PLACES)
  return { bar, tiles: screens.filter((screen) => !bar.includes(screen)) }
}

/** How many aanvragen on both sites wait for an answer (Melding: TAK-0665), shown where Aanvragen is. */
export function inquiriesToAnswer(user: { readonly inquiries_shop?: number; readonly inquiries_service?: number } | null): number {
  return (user?.inquiries_shop ?? 0) + (user?.inquiries_service ?? 0)
}

/** Whether this user may open the screen at `to` (used by the screens themselves as their gate). */
export function screenAllowed(to: string, can: (right: string) => boolean, isOn: (module: string) => boolean): boolean {
  return screensFor(can, isOn).some((screen) => screen.to === to)
}
