/**
 * Beheer screens (route name) that belong to a module and disappear with it. Kept out of navigation.ts so it stays out
 * of the main bundle: the route guard and the Beheer menu load it on demand.
 */
export const beheerScreenModules: Readonly<Record<string, string>> = {
  sprinklers: 'beregening',
  'beheer-plans': 'plannen',
  dpd: 'orderpick',
  mollie: 'webshop',
  'quote-follow-up': 'offerte-opvolging',
  'installation-templates': 'offertes',
  'payment-schedules': 'offertes',
  'route-service': 'offertes',
  'label-templates': 'etiketten',
  kpis: 'dashboard-cijfers',
  'season-reminders': 'seizoensherinneringen',
  'visma-settings': 'visma',
  'ai-connector': 'ai-koppeling',
}

/** The module of a Beheer screen by route name: the map above, plus every `webshop-` screen belongs to the webshop. */
export function moduleOfBeheerScreen(name: string | null): string | null {
  if (name === null) return null
  return beheerScreenModules[name] ?? (name.startsWith('webshop-') ? 'webshop' : null)
}
