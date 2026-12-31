// The head of a CMS page: what the old contentPage(), aboutPage() and the knowledge base renderers pass to layout() besides the body.
import type { CmsPageModel } from '../model'
import { renderHead } from '../head'
import { mayShowLeadTime } from '../lead-time'

/**
 * The head HTML and body tag of a CMS page.
 * @param model The view model of the page.
 * @param rootPrefix Extra relative path for the /test/ address (empty on the real address).
 * @returns The head HTML and the opening body tag.
 */
export function cmsPageHead(model: CmsPageModel, rootPrefix = ''): { head: string; bodyOpen: string } {
  return renderHead(model.head, model.layout, `${rootPrefix}${model.root}`, {
    subItemScript: model.scripts.subItems,
    productCards: model.scripts.productCards,
    specHelp: mayShowLeadTime(model),
    canonical: model.canonical,
  })
}
