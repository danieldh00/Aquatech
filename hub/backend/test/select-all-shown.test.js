// FU-31: "alles selecteren" in lijsten met paginering raakt alleen de rijen die in beeld staan.

const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const FRONTEND = path.join(__dirname, '..', '..', 'frontend');

test('archiveren, AI-teksten en te picken kiezen alleen de zichtbare rijen via AquatechPager.shownIds', () => {
  for (const file of ['shared/archive-ui.js', 'artikelen/item-texts.js', 'webshop-bestellingen/te-picken.js']) {
    const source = fs.readFileSync(path.join(FRONTEND, file), 'utf8');
    assert.match(source, /AquatechPager\.shownIds\(/, `${file} gebruikt shownIds`);
  }
});
