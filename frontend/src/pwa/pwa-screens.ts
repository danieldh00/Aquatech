/**
 * The screens of the mobile app (Melding: TAK-0036). The app shows only these: the ☰ menu lists them and the big
 * buttons on the start screen are the ones marked `quick`. Nothing links to the pc screens of /app/ (the owner's
 * wish: in the app only the things of the app). Each screen shows only when the user's role and the modules allow it.
 */
export interface PwaScreen {
  readonly label: string
  /** Short line under the button on the start screen. */
  readonly hint: string
  /** Path inside the app (router base /pwa/). */
  readonly to: string
  readonly icon: string
  readonly group: 'Werk' | 'Verkoop' | 'Inkoop' | 'Magazijn' | null
  readonly right: string | null
  readonly modules: readonly string[]
  readonly quick: boolean
}

export const PWA_SCREENS: readonly PwaScreen[] = [
  { label: 'Start', hint: '', to: '/', icon: 'home', group: null, right: null, modules: [], quick: false },
  // No switch per screen: the right of the role and the module a screen works on decide (Melding: TAK-0470).
  { label: 'Planning', hint: 'Dag en week', to: '/planning', icon: 'calendar', group: 'Werk', right: 'mobiel.planning', modules: ['planning', 'werkorders'], quick: true },
  { label: 'Werkbon', hint: 'Afmelden', to: '/werkbonnen', icon: 'clipboard', group: 'Werk', right: 'mobiel.werkorders', modules: ['werkorders'], quick: true },
  { label: 'Klanten', hint: 'Opzoeken en bellen', to: '/klanten', icon: 'user', group: 'Verkoop', right: 'mobiel.klanten', modules: [], quick: true },
  // The same right as Klanten: on the pc the aanvragen follow that domain too (ADR 0191).
  { label: 'Aanvragen', hint: 'Lezen en beantwoorden', to: '/aanvragen', icon: 'mail', group: 'Verkoop', right: 'mobiel.klanten', modules: [], quick: true },
  { label: 'Voorraad', hint: 'Scan of zoek', to: '/voorraad', icon: 'tag', group: 'Magazijn', right: 'mobiel.artikelen', modules: ['voorraad'], quick: true },
  { label: 'Offerte', hint: 'Snel een concept', to: '/offerte', icon: 'quote', group: 'Verkoop', right: 'mobiel.offertes+offertes.bewerken', modules: ['offertes'], quick: true },
  { label: 'Facturen', hint: 'Openstaand', to: '/facturen', icon: 'invoice', group: 'Verkoop', right: 'mobiel.facturen', modules: ['facturen'], quick: true },
  { label: 'Cijfers website', hint: 'Bezoek en Google', to: '/websitecijfers', icon: 'chart', group: 'Verkoop', right: 'mobiel.rapportages', modules: [], quick: true },
  { label: 'Gesprek vastleggen', hint: 'WhatsApp of plakken', to: '/gesprek', icon: 'handshake', group: 'Inkoop', right: 'mobiel.inkoop+inkoop.bewerken', modules: ['voorraad'], quick: true },
  { label: 'Inkooporders', hint: 'Status en datums', to: '/inkooporders', icon: 'truck', group: 'Inkoop', right: 'mobiel.inkoop', modules: ['voorraad'], quick: true },
  { label: 'Picken', hint: 'Orders verzamelen', to: '/picken', icon: 'box', group: 'Magazijn', right: 'mobiel.magazijn', modules: ['orderpick'], quick: true },
  { label: 'Ontvangen', hint: 'Scannen', to: '/ontvangst', icon: 'clipboard', group: 'Magazijn', right: 'voorraad.bewerken+mobiel.magazijn|mobiel.voorraad', modules: ['orderpick', 'ontvangst'], quick: true },
  { label: 'Tellen', hint: 'Voorraadtelling', to: '/tellen', icon: 'table', group: 'Magazijn', right: 'mobiel.magazijn|mobiel.voorraad', modules: ['orderpick', 'voorraadtelling'], quick: true },
  // Last: everyone with the app has it, and the tab bar has room for only a few of the screens.
  { label: 'Notities', hint: 'Taken en notities', to: '/notities', icon: 'news', group: 'Werk', right: 'mobiel.app', modules: [], quick: true },
]

/** The screens this user may open: the right of the role (none for Start) and every module of the screen switched on. */
export function screensFor(can: (right: string) => boolean, isOn: (module: string) => boolean): PwaScreen[] {
  return PWA_SCREENS.filter((screen) => (screen.right === null || can(screen.right)) && screen.modules.every(isOn))
}

/** Whether this user may open the screen at `to` (used by the screens themselves as their gate). */
export function screenAllowed(to: string, can: (right: string) => boolean, isOn: (module: string) => boolean): boolean {
  return screensFor(can, isOn).some((screen) => screen.to === to)
}
