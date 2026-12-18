import { globalIgnores } from 'eslint/config'
import { defineConfigWithVueTs, vueTsConfigs } from '@vue/eslint-config-typescript'
import pluginVue from 'eslint-plugin-vue'
import pluginVitest from '@vitest/eslint-plugin'
import skipFormatting from 'eslint-config-prettier/flat'

export default defineConfigWithVueTs(
  {
    name: 'app/files-to-lint',
    files: ['**/*.{vue,ts,mts,tsx}'],
  },

  // The planner core is the unchanged JavaScript of the old planner (ADR 0075); its typed front is plan-builder.d.ts.
  globalIgnores(['**/dist/**', '**/dist-ssr/**', '**/dist-shop-ssr/**', '**/coverage/**', 'src/planner/kern/*.js', 'src/planner/ui/*.js', 'public/vendor/**', 'public/beregening/**', 'shop-assets/**']),

  ...pluginVue.configs['flat/recommended'],
  vueTsConfigs.strictTypeChecked,

  {
    ...pluginVitest.configs.recommended,
    files: ['src/**/__tests__/*'],
  },

  skipFormatting,
)
