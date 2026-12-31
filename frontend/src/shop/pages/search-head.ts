// The head of the search page: what the old searchPage() passes to layout() besides the body (no canonical: noindex).
import type { SearchPageModel } from '../model'
import { renderHead } from '../head'
import { mayShowLeadTime } from '../lead-time'

/**
 * The head HTML and body tag of the search page.
 * @param model The view model of the page.
 * @param rootPrefix Extra relative path for the /test/ address (empty on the real address).
 * @returns The head HTML and the opening body tag.
 */
export function searchPageHead(model: SearchPageModel, rootPrefix = ''): { head: string; bodyOpen: string } {
  return renderHead(model.head, model.layout, `${rootPrefix}${model.root}`, {
    subItemScript: model.scripts.subItems,
    productCards: model.scripts.productCards,
    specHelp: mayShowLeadTime(model) || model.specFilters?.groups.some((group) => group.help),
    canonical: false,
  })
}
