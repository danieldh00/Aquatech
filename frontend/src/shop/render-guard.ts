// Makes a failing component fail the whole render. Vue's server renderer reports an error inside a component to the
// app's error handler and goes on, so a page whose view model lacks a field arrived at the browser cut off halfway
// (an unclosed header, no menu). A cut-off page is worse than the old page, so the render must throw instead and
// Laravel then hands the request over to the old storefront.
import type { App } from 'vue'

/** What the guard offers after the render. */
export interface RenderGuard {
  /** Throws the first error a component reported during the render, if any. */
  assertClean: () => void
}

/**
 * Installs an error handler on the app that remembers the first component error.
 * @param app The server-side app, before it renders.
 * @returns The guard to check after the render.
 */
export function guardRender(app: App): RenderGuard {
  const errors: unknown[] = []
  app.config.errorHandler = (error: unknown): void => {
    errors.push(error)
  }
  return {
    assertClean: (): void => {
      if (errors.length > 0) throw errors[0] instanceof Error ? errors[0] : new Error(String(errors[0]))
    },
  }
}
