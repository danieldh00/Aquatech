// The head of the wholesale window: what the old wholesalePage() passes to layout() besides the body (script groothandel.js, noindex).
import type { WholesalePageModel } from '../model'
import { renderHead } from '../head'
import { mayShowLeadTime } from '../lead-time'

/**
 * The head HTML and body tag of the wholesale window.
 * @param model The view model of the page.
 * @param rootPrefix Extra relative path for the /test/ address (empty on the real address).
 * @returns The head HTML and the opening body tag.
 */
export function wholesalePageHead(model: WholesalePageModel, rootPrefix = ''): { head: string; bodyOpen: string } {
  return renderHead(model.head, model.layout, `${rootPrefix}${model.root}`, {
    subItemScript: model.scripts.subItems,
    productCards: model.scripts.productCards,
    extraScript: model.scripts.extra,
    specHelp: mayShowLeadTime(model),
    canonical: model.canonical,
  })
}
