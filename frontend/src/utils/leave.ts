/**
 * Leaves the SPA for another site (an AI app after the consent). Kept apart so tests can replace it: jsdom does not
 * navigate.
 */
export function leaveApp(url: string): void {
  window.location.assign(url)
}
