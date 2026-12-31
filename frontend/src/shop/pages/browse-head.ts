// The head of a main category or category page: what the old browsePage() passes to layout() besides the body.
import type { BrowsePageModel } from '../model'
import { renderHead } from '../head'
import { mayShowLeadTime } from '../lead-time'

/**
 * The head HTML and body tag of a browse page.
 * @param model The view model of the page.
 * @param rootPrefix Extra relative path for the /test/ address (empty on the real address).
 * @returns The head HTML and the opening body tag.
 */
export function browsePageHead(model: BrowsePageModel, rootPrefix = ''): { head: string; bodyOpen: string } {
  return renderHead(model.head, model.layout, `${rootPrefix}${model.root}`, {
    subItemScript: model.scripts.subItems,
    productCards: model.scripts.productCards,
    specHelp: mayShowLeadTime(model) || model.specFilters?.groups.some((group) => group.help),
    canonical: true,
  })
}
