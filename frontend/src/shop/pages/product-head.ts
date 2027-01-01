// The head of the product page: what the old productPage() passes to layout() besides the body.
import type { ProductPageModel } from '../model'
import { renderHead } from '../head'
import { mayShowLeadTime } from '../lead-time'
import { SHOWN_SPECIFICATIONS } from '../specifications'

/**
 * The head HTML and body tag of the product page.
 * @param model The view model of the page.
 * @param rootPrefix Extra relative path for the /test/ address (empty on the real address).
 * @returns The head HTML and the opening body tag.
 */
export function productPageHead(model: ProductPageModel, rootPrefix = ''): { head: string; bodyOpen: string } {
  const cards = model.related ? model.related.fits.length + model.related.together.length : 0
  return renderHead(model.head, model.layout, `${rootPrefix}${model.root}`, {
    subItemScript: Boolean(model.chosen) || model.packagings.length > 0,
    productCards: cards > 0,
    cartForm: true,
    specHelp: mayShowLeadTime(model) || model.details.specifications.some((entry) => entry.help),
    extraScript: [
      ...(model.images ? ['productfotos.js'] : []),
      ...(model.details.pumpCurves ? ['pompcurve.js'] : []),
      ...(model.details.specifications.length > SHOWN_SPECIFICATIONS ? ['specificaties.js'] : []),
    ],
    canonical: true,
  })
}
