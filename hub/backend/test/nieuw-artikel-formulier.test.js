// Nieuw artikel (TAK-0004): het artikelscherm heeft één formulier voor nieuw en bewerken. Deze test bewaakt de opzet in de bron,
// want de schermen zelf draaien alleen in een browser.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const path = require('path');

const DIR = path.join(__dirname, '..', '..', 'frontend', 'artikelen');
/**
 * Leest een bestand van de module Artikelen.
 * @param {string} file Bestandsnaam.
 * @returns {string} De inhoud.
 */
const read = (file) => fs.readFileSync(path.join(DIR, file), 'utf8');

test('er is geen apart formulier voor een nieuw artikel meer en de velden alleen voor nieuw staan in het bewerkformulier', () => {
  const html = read('index.html');
  assert.ok(!html.includes('id="new-form"'));
  const form = html.slice(html.indexOf('<form id="edit-form"'), html.indexOf('</form>', html.indexOf('<form id="edit-form"')));
  for (const name of ['subGroupId', 'diameter', 'thread', 'onHand']) {
    assert.match(form, new RegExp(`<label data-new-only[^>]*>[^<]*<(input|select) name="${name}"`), `${name} hoort alleen bij nieuw`);
  }
  // Elk blok dat een bestaand artikel nodig heeft is bij nieuw verborgen.
  for (const id of ['d-stats', 'move-form', 'd-costs', 'd-suppliers', 'd-packagings', 'd-sub-items', 'd-res-card', 'd-moves-card']) {
    assert.match(html, new RegExp(`id="${id}"[^>]*data-existing-only`), `${id} hoort bij een bestaand artikel`);
  }
});

test('opslaan van een nieuw artikel wacht op de categorielijst en blijft na het aanmaken nooit in de nieuw-modus', () => {
  const source = read('new-item.js');
  const create = source.slice(source.indexOf('async function create('), source.indexOf('function setupNew('));
  // De knop staat uit vóór het wachten op de categorielijst (geen dubbele aanmaak bij een dubbele klik).
  assert.ok(create.indexOf('submitButton.disabled = true') < create.indexOf('fillCategories('));
  // De categorie wordt eerst geladen, daarna gecontroleerd.
  assert.ok(create.indexOf('fillCategories(') > -1 && create.indexOf('fillCategories(') < create.indexOf('Kies een webshopcategorie'));
  // Vóór het openen van het nieuwe artikel is de nieuw-modus verlaten, en alleen het aanmaken zelf staat in de try.
  assert.ok(create.indexOf("api('stock/items'") < create.indexOf('leaveNew()'));
  assert.ok(create.indexOf('leaveNew()') < create.indexOf('await openItem('));
  assert.strictEqual((create.match(/\btry \{/g) || []).length, 1);
});

test('een nieuw artikel gebruikt dezelfde velden als bewerken (itemFields) en het adres ?nieuw=1 opent de nieuw-modus', () => {
  const main = read('artikelen.js');
  assert.match(main, /body: itemFields\(editForm, state\.item\.groupId\)/);
  assert.match(main, /params\.get\('nieuw'\)/);
});
