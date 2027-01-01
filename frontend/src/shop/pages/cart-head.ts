// The head of the cart page: what the old cartPage() passes to layout() besides the body (script winkelwagen.js, noindex).
import type { CartPageModel } from '../model'
import { renderHead } from '../head'
import { mayShowLeadTime } from '../lead-time'

/**
 * The head HTML and body tag of the cart page.
 * @param model The view model of the page.
 * @param rootPrefix Extra relative path for the /test/ address (empty on the real address).
 * @returns The head HTML and the opening body tag.
 */
export function cartPageHead(model: CartPageModel, rootPrefix = ''): { head: string; bodyOpen: string } {
  return renderHead(model.head, model.layout, `${rootPrefix}${model.root}`, {
    subItemScript: model.scripts.subItems,
    productCards: model.scripts.productCards,
    extraScript: model.scripts.extra,
    specHelp: mayShowLeadTime(model),
    canonical: model.canonical,
  })
}
