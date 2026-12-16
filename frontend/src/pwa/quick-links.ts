/**
 * The big buttons on the start screen of the mobile app (Melding: TAK-0036). They are extra shortcuts only: each one
 * opens a screen of the app that is also in the ☰ menu, and shows only when the user's role and the modules allow it.
 */
export interface QuickLink {
  readonly label: string
  readonly hint: string
  readonly href: string
  readonly right: string
  readonly modules: readonly string[]
}

export const QUICK_LINKS: readonly QuickLink[] = [
  { label: 'Gesprek vastleggen', hint: 'WhatsApp of plakken', href: '/pwa/gesprek', right: 'pwa.inkoop', modules: ['voorraad'] },
  { label: 'Inkooporders', hint: 'Status en datums', href: '/pwa/inkooporders', right: 'pwa.inkoop', modules: ['voorraad'] },
  { label: 'Scannen', hint: 'Ontvangst', href: '/app/orderpick/ontvangen', right: 'orderpick', modules: ['orderpick', 'ontvangst'] },
  { label: 'Bestellingen', hint: 'Te verwerken', href: '/app/bestellingen', right: 'beheer', modules: ['webshop'] },
  { label: 'Artikelen', hint: 'Voorraad en prijzen', href: '/app/artikelen/overzicht', right: 'voorraad', modules: ['voorraad'] },
]

/** The buttons this user may use: the right of the role and every module of the button switched on. */
export function quickLinksFor(can: (right: string) => boolean, isOn: (module: string) => boolean): QuickLink[] {
  return QUICK_LINKS.filter((link) => can(link.right) && link.modules.every(isOn))
}
