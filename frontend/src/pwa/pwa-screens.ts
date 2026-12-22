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
  // Every part has its own switch in Beheer > Modules (pwa-…) and also follows the module it works on.
  { label: 'Planning', hint: 'Dag en week', to: '/planning', icon: 'calendar', group: 'Werk', right: 'mobiel.planning', modules: ['pwa-planning', 'planning', 'werkorders'], quick: true },
  { label: 'Werkbon', hint: 'Afmelden', to: '/werkbonnen', icon: 'clipboard', group: 'Werk', right: 'mobiel.werkorders', modules: ['pwa-werkbon', 'werkorders'], quick: true },
  { label: 'Klanten', hint: 'Opzoeken en bellen', to: '/klanten', icon: 'user', group: 'Verkoop', right: 'mobiel.klanten', modules: ['pwa-klanten'], quick: true },
  { label: 'Voorraad', hint: 'Scan of zoek', to: '/voorraad', icon: 'tag', group: 'Magazijn', right: 'mobiel.artikelen', modules: ['pwa-voorraad', 'voorraad'], quick: true },
  { label: 'Offerte', hint: 'Snel een concept', to: '/offerte', icon: 'quote', group: 'Verkoop', right: 'mobiel.offertes+offertes.bewerken', modules: ['pwa-offerte', 'offertes'], quick: true },
  { label: 'Facturen', hint: 'Openstaand', to: '/facturen', icon: 'invoice', group: 'Verkoop', right: 'mobiel.facturen', modules: ['pwa-facturen', 'facturen'], quick: true },
  { label: 'Gesprek vastleggen', hint: 'WhatsApp of plakken', to: '/gesprek', icon: 'handshake', group: 'Inkoop', right: 'mobiel.inkoop+inkoop.bewerken', modules: ['pwa-inkoop', 'voorraad'], quick: true },
  { label: 'Inkooporders', hint: 'Status en datums', to: '/inkooporders', icon: 'truck', group: 'Inkoop', right: 'mobiel.inkoop', modules: ['pwa-inkoop', 'voorraad'], quick: true },
  { label: 'Picken', hint: 'Orders verzamelen', to: '/picken', icon: 'box', group: 'Magazijn', right: 'mobiel.magazijn', modules: ['pwa-magazijn', 'orderpick'], quick: true },
  { label: 'Ontvangen', hint: 'Scannen', to: '/ontvangst', icon: 'clipboard', group: 'Magazijn', right: 'voorraad.bewerken+mobiel.magazijn|mobiel.voorraad', modules: ['pwa-magazijn', 'orderpick', 'ontvangst'], quick: true },
  { label: 'Tellen', hint: 'Voorraadtelling', to: '/tellen', icon: 'table', group: 'Magazijn', right: 'mobiel.magazijn|mobiel.voorraad', modules: ['pwa-magazijn', 'orderpick', 'voorraadtelling'], quick: true },
  // Last: everyone with the app has it, and the tab bar has room for only a few of the screens.
  { label: 'Notities', hint: 'Taken en notities', to: '/notities', icon: 'news', group: 'Werk', right: 'mobiel.app', modules: ['pwa-notities'], quick: true },
]

/** The screens this user may open: the right of the role (none for Start) and every module of the screen switched on. */
export function screensFor(can: (right: string) => boolean, isOn: (module: string) => boolean): PwaScreen[] {
  return PWA_SCREENS.filter((screen) => (screen.right === null || can(screen.right)) && screen.modules.every(isOn))
}

/** Whether this user may open the screen at `to` (used by the screens themselves as their gate). */
export function screenAllowed(to: string, can: (right: string) => boolean, isOn: (module: string) => boolean): boolean {
  return screensFor(can, isOn).some((screen) => screen.to === to)
}
