import { globalIgnores } from 'eslint/config'
import { defineConfigWithVueTs, vueTsConfigs } from '@vue/eslint-config-typescript'
import pluginVue from 'eslint-plugin-vue'
import pluginVitest from '@vitest/eslint-plugin'
import pluginA11y from 'eslint-plugin-vuejs-accessibility'
import skipFormatting from 'eslint-config-prettier/flat'

export default defineConfigWithVueTs(
  {
    name: 'app/files-to-lint',
    files: ['**/*.{vue,ts,mts,tsx}'],
  },

  // The planner core is the unchanged JavaScript of the old planner (ADR 0075); its typed front is plan-builder.d.ts.
  globalIgnores(['**/dist/**', '**/dist-ssr/**', '**/dist-shop-ssr/**', '**/dist-website/**', '**/dist-website-ssr/**', 'website-assets/**', '**/coverage/**', 'src/planner/kern/*.js', 'src/planner/ui/*.js', 'public/vendor/**', 'public/beregening/**', 'shop-assets/**']),

  ...pluginVue.configs['flat/recommended'],
  vueTsConfigs.strictTypeChecked,
  ...pluginA11y.configs['flat/recommended'],
  {
    name: 'app/a11y',
    files: ['**/*.vue'],
    rules: {
      // A label that wraps its control or points at it with for/id both name it for assistive technology.
      'vuejs-accessibility/label-has-for': ['error', { required: { some: ['nesting', 'id'] } }],
    },
  },
  {
    // Questions go in the app's own dialog: askConfirm and askText in src/components/ui/ask-confirm.ts (Melding: TAK-0453).
    name: 'app/no-browser-dialogs',
    files: ['src/**/*.{vue,ts}'],
    rules: { 'no-alert': 'error' },
  },
  {
    // Baseline (Melding: TAK-0308): the files below had findings when the a11y lint was added. They are not fixed here
    // because that changes the DOM; fix a file and remove it from this list. New files are checked in full.
    name: 'app/a11y-baseline',
    files: [
      'src/components/AppHeader.vue',
      'src/components/articles/ArticleGroupsMergeDialog.vue',
      'src/components/articles/ArticlePriceHistory.vue',
      'src/components/articles/ArticleSubItems.vue',
      'src/components/articles/ArticleSuppliers.vue',
      'src/components/articles/ArticleToGroupDialog.vue',
      'src/components/ui/UiPager.vue',
      'src/components/ui/UnsavedChangesDialog.vue',
      'src/views/LocatiesView.vue',
      'src/views/SpecificatiesView.vue',
      'src/views/facturen/FacturenView.vue',
      'src/views/inkoop/InkoopordersView.vue',
      'src/views/planner/PlannenView.vue',
      'src/views/portaal/PortalModal.vue',
      'src/views/portaal/PortalPhotoView.vue',
      'src/views/webshop/inhoud/ImagePicker.vue',
      'src/views/werkorders/PlanningView.vue',
      'src/views/werkorders/VandaagBlok.vue',
      'src/views/werkorders/WerkorderView.vue',
    ],
    rules: {
      'vuejs-accessibility/aria-props': 'off',
      'vuejs-accessibility/click-events-have-key-events': 'off',
      'vuejs-accessibility/form-control-has-label': 'off',
      'vuejs-accessibility/label-has-for': 'off',
      'vuejs-accessibility/no-autofocus': 'off',
      'vuejs-accessibility/no-static-element-interactions': 'off',
    },
  },

  {
    // The website aquatechservice.nl keeps the markup of the old site, so its pages and CSS stay the same (ADR 0196). The server cleans
    // every html text (RichHtml); a comment in these templates would end up in the page.
    name: 'app/website-markup',
    files: ['src/website/**/*.vue'],
    rules: {
      'vue/no-v-html': 'off',
      'vue/attributes-order': 'off',
      'vuejs-accessibility/click-events-have-key-events': 'off',
      'vuejs-accessibility/form-control-has-label': 'off',
      'vuejs-accessibility/no-static-element-interactions': 'off',
    },
  },

  {
    // The html of a text block is cleaned by the server on saving (BlockSanitizer). A comment in this template would end up
    // in the page and break the comparison of the blocks, so the rule is off here instead of on the line.
    name: 'app/shop-block-html',
    files: ['src/shop/components/BlockBody.vue'],
    rules: { 'vue/no-v-html': 'off' },
  },

  {
    ...pluginVitest.configs.recommended,
    files: ['src/**/__tests__/*'],
  },

  skipFormatting,
)
