// View model of the contact page for the Vue page in the new stack (ADR 0154, Melding: TAK-0171): /contact/.
// Resolves what contactPage() in storefront-pages.js decides (the contact tiles from Beheer, whether the form works, the
// outcome of a send, the values filled in) and returns it as plain JSON. Paths are root-less (the Vue page adds the
// relative root), so the same model also serves the /test/ address. The contract is frontend/shop/model.ts.

// @ts-check
const { phoneLink } = require('./storefront-pages');
const { SUBJECTS } = require('./contact');
const { headModelOf, layoutModelOf, shopName } = require('./storefront-vue-model');

/** The slug of the FAQ page the third tile points at (as in storefront-pages.js). */
const FAQ_SLUG = 'veelgestelde-vragen';

/**
 * The model of the contact page.
 * @param {{ groups: Record<string, any>[], formOn: boolean, sent?: boolean, error?: string, values?: Record<string, string>, openedAt: number, content: { site: Record<string, any>, pages: Record<string, any>[] }, shop: Record<string, any>, plannerOn: boolean }} input The inputs of contactPage() plus the visitor's flags.
 * @returns {Record<string, any>} The view model (frontend/shop/model.ts, ContactPageModel).
 */
function contactPageModel({ groups, formOn, sent = false, error = '', values = {}, openedAt, content, shop, plannerOn }) {
  const contact = content.site.contact;
  return {
    layout: layoutModelOf(content, shop, groups, plannerOn),
    head: { ...headModelOf(shop, { title: `Contact \u2013 ${shopName}`, description: `Neem contact op met ${shopName}: bel, mail of stuur een bericht.`, canonicalPath: 'contact/', ogImage: '', ogType: 'website', jsonLd: [] }), events: '' },
    canonical: true,
    root: '../',
    scripts: { subItems: false, productCards: false },
    page: {
      kind: 'contact',
      phone: contact.phone ? { text: contact.phone, link: phoneLink(contact.phone) } : null,
      email: contact.email || '',
      faqSlug: FAQ_SLUG,
      formOn: Boolean(formOn),
      sent: Boolean(sent),
      error,
      values,
      openedAt: Math.floor(openedAt),
      subjects: SUBJECTS.map(([key, label]) => ({ key, label })),
    },
  };
}

module.exports = { contactPageModel };
