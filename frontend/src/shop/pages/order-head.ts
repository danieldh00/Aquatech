// The head of a checkout or order page (Melding: TAK-0179): what the old checkoutPage(), checkoutLoginPage() and
// orderPage() pass to layout() besides the body (always noindex; adres.js + afrekenen.js on the form, pakbon.js on a
// dropship order and the automatic redirect to the payment page right after ordering).
import type { OrderPageModel } from '../model'
import { renderHead } from '../head'
import { mayShowLeadTime } from '../lead-time'

/**
 * The head HTML and body tag of a checkout or order page.
 * @param model The view model of the page.
 * @param rootPrefix Extra relative path for the /test/ address (empty on the real address).
 * @returns The head HTML and the opening body tag.
 */
export function orderPageHead(model: OrderPageModel, rootPrefix = ''): { head: string; bodyOpen: string } {
  return renderHead(model.head, model.layout, `${rootPrefix}${model.root}`, {
    subItemScript: false,
    productCards: false,
    specHelp: mayShowLeadTime(model),
    canonical: model.canonical,
    extraScript: model.scripts,
    // The /test/ preview sends the visitor to the payment address of the real order page.
    refresh: model.refresh && rootPrefix && model.page.kind === 'order' ? `${rootPrefix}${model.root}bestelling/${model.page.id}/${model.refresh}` : model.refresh,
  })
}
