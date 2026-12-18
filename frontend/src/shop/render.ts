// Turns the server-rendered Vue output of a shop page into the plain HTML of the old storefront: without the Inertia
// wrapper and page data (the shop pages are not hydrated, ADR 0154) and without Vue's fragment and v-if markers.

/** The opening tag Inertia puts around the server-rendered app. */
const WRAPPER_OPEN = '<div data-server-rendered="true" id="app">'

/**
 * The inner HTML of the Inertia SSR body: drops the data-page script (it would publish the whole view model) and the wrapper div.
 * @param body The body Inertia returned.
 * @returns The page HTML only.
 */
export function unwrapInertiaBody(body: string): string {
  const start = body.indexOf(WRAPPER_OPEN)
  const end = body.lastIndexOf('</div>')
  if (start < 0 || end < start) throw new Error('Unexpected Inertia SSR body')
  return stripVueMarkers(body.slice(start + WRAPPER_OPEN.length, end))
}

/**
 * Removes the comment markers Vue's server renderer writes for fragments and empty v-if branches. User text never
 * contains a comment (Vue escapes `<`), so only these markers match.
 * @param html The rendered HTML.
 * @returns The HTML without the markers.
 */
export function stripVueMarkers(html: string): string {
  return html.replace(/<!--(?:\[|\]|v-if|)-->/g, '')
}

/**
 * The full HTML document of a shop page, as the old layout() writes it.
 * @param head The inner HTML of <head>.
 * @param bodyOpen The opening body tag.
 * @param body The page HTML.
 * @returns The document.
 */
export function shopDocument(head: string, bodyOpen: string, body: string): string {
  return `<!doctype html>\n<html lang="nl">\n<head>${head}</head>\n${bodyOpen}\n${body}\n</body>\n</html>\n`
}
