/**
 * Whether the planner shows the link back to the webshop and the button "Alles in winkelwagen" (ADR 0077).
 * Same rule as `/api/config` of the old app: the webshop is on, ordering only when "Bestellen en afrekenen" is on too.
 * The modules come from /api/me; the shop itself checks prices, stock and the visitor again.
 */
export interface PlannerShop {
  ordering: boolean
}

/** The shop of the planner from the module switches of /api/me; null while the webshop is off. */
export function plannerShopOf(modules: Record<string, boolean> | undefined): PlannerShop | null {
  if (modules?.webshop !== true) return null
  return { ordering: modules['webshop-bestellen'] === true }
}
