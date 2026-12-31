// The head of the contact page: what the old contactPage() passes to layout() besides the body (canonical, no scripts).
import type { ContactPageModel } from '../model'
import { renderHead } from '../head'
import { mayShowLeadTime } from '../lead-time'

/**
 * The head HTML and body tag of the contact page.
 * @param model The view model of the page.
 * @param rootPrefix Extra relative path for the /test/ address (empty on the real address).
 * @returns The head HTML and the opening body tag.
 */
export function contactPageHead(model: ContactPageModel, rootPrefix = ''): { head: string; bodyOpen: string } {
  return renderHead(model.head, model.layout, `${rootPrefix}${model.root}`, {
    subItemScript: model.scripts.subItems,
    productCards: model.scripts.productCards,
    specHelp: mayShowLeadTime(model),
    canonical: model.canonical,
  })
}
