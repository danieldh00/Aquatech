// The head of an account page (Melding: TAK-0168): what the old account renderers pass to layout() besides the body
// (always noindex, no canonical address, and account-link.js on the password and e-mail pages that read #t=).
import type { AccountPageModel } from '../model'
import { renderHead } from '../head'
import { mayShowLeadTime } from '../lead-time'

/**
 * The head HTML and body tag of an account page.
 * @param model The view model of the page.
 * @param rootPrefix Extra relative path for the /test/ address (empty on the real address).
 * @returns The head HTML and the opening body tag.
 */
export function accountPageHead(model: AccountPageModel, rootPrefix = ''): { head: string; bodyOpen: string } {
  return renderHead(model.head, model.layout, `${rootPrefix}${model.root}`, {
    subItemScript: false,
    productCards: false,
    specHelp: mayShowLeadTime(model),
    canonical: model.canonical,
    extraScript: model.scripts.page,
  })
}
