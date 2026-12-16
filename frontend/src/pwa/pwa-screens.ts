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
  readonly group: 'Inkoop' | 'Magazijn' | null
  readonly right: string | null
  readonly modules: readonly string[]
  readonly quick: boolean
}

export const PWA_SCREENS: readonly PwaScreen[] = [
  { label: 'Start', hint: '', to: '/', icon: 'home', group: null, right: null, modules: [], quick: false },
  { label: 'Gesprek vastleggen', hint: 'WhatsApp of plakken', to: '/gesprek', icon: 'handshake', group: 'Inkoop', right: 'pwa.inkoop', modules: ['voorraad'], quick: true },
  { label: 'Inkooporders', hint: 'Status en datums', to: '/inkooporders', icon: 'truck', group: 'Inkoop', right: 'pwa.inkoop', modules: ['voorraad'], quick: true },
  { label: 'Picken', hint: 'Orders verzamelen', to: '/picken', icon: 'box', group: 'Magazijn', right: 'orderpick', modules: ['orderpick'], quick: true },
  { label: 'Ontvangen', hint: 'Scannen', to: '/ontvangst', icon: 'clipboard', group: 'Magazijn', right: 'pwa.ontvangst', modules: ['orderpick', 'ontvangst'], quick: true },
  { label: 'Tellen', hint: 'Voorraadtelling', to: '/tellen', icon: 'table', group: 'Magazijn', right: 'orderpick', modules: ['orderpick', 'voorraadtelling'], quick: true },
]

/** The screens this user may open: the right of the role (none for Start) and every module of the screen switched on. */
export function screensFor(can: (right: string) => boolean, isOn: (module: string) => boolean): PwaScreen[] {
  return PWA_SCREENS.filter((screen) => (screen.right === null || can(screen.right)) && screen.modules.every(isOn))
}

/** Whether this user may open the screen at `to` (used by the screens themselves as their gate). */
export function screenAllowed(to: string, can: (right: string) => boolean, isOn: (module: string) => boolean): boolean {
  return screensFor(can, isOn).some((screen) => screen.to === to)
}
