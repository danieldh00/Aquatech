import { fileURLToPath } from 'node:url'
import { mergeConfig, defineConfig, configDefaults } from 'vitest/config'
import viteConfig from './vite.config.ts'

export default mergeConfig(
  viteConfig,
  defineConfig({
    test: {
      environment: 'jsdom',
      exclude: [...configDefaults.exclude, 'e2e/**'],
      root: fileURLToPath(new URL('./', import.meta.url)),
      coverage: {
        provider: 'v8',
        // Unit-tested logic. Views, the router and the entry point are covered by Playwright e2e tests (P0.5).
        include: ['src/api/**', 'src/components/**', 'src/composables/**', 'src/utils/**'],
        exclude: ['**/__tests__/**'],
        reporter: ['text', 'json-summary'],
        thresholds: { lines: 80, functions: 80, branches: 80, statements: 80 },
      },
    },
  }),
)
