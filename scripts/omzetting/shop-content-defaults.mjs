// Writes backend/resources/webshop/shop-content-defaults.json from the old app (hub/): the default blocks of the start
// page, the default menu tree, the start text of "Over ons", the legal pages (with the default contact details), the
// picture files the shop serves (asset:<name>), the notice colours and the product groups (ADR 0138). Run again after a
// change to one of those in hub/; ShopContentDefaultsTest compares the tree and the picture list with hub/.
//
//   node scripts/omzetting/shop-content-defaults.mjs
import { createRequire } from 'node:module';
import { readdirSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const require = createRequire(join(root, 'hub/backend/src/webshop/shop-content.js'));
const content = require('./shop-content.js');
const { DEFAULT_TREE } = require('./category-tree.js');
const { legalDefaults } = require('./legal-pages.js');
const { GROUP_NAMES } = require('./storefront-data.js');

const assets = readdirSync(join(root, 'hub/backend/src/webshop/assets')).filter((name) => /\.(png|jpe?g|webp)$/i.test(name)).sort();
const defaults = {
  site: content.DEFAULT_SITE,
  menu: { roots: DEFAULT_TREE },
  aboutBody: content.DEFAULT_ABOUT_BODY,
  legal: legalDefaults(content.DEFAULT_SITE.contact),
  assets,
  noticeColors: content.NOTICE_COLORS,
  groups: GROUP_NAMES,
};
writeFileSync(join(root, 'backend/resources/webshop/shop-content-defaults.json'), `${JSON.stringify(defaults, null, 1)}\n`);
console.log(`Geschreven: ${assets.length} afbeeldingen, ${Object.keys(defaults.legal).length} juridische pagina's.`);
