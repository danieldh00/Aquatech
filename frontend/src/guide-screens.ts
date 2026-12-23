/**
 * Whether a guide is about this page (Melding: TAK-0401): one of its screens is the page, or a page above it.
 *
 * @param screens paths of the guide.
 * @param path path of the open page.
 */
export function isGuideFor(screens: readonly string[], path: string): boolean {
  return screens.some((screen) => path === screen || path.startsWith(`${screen}/`))
}
