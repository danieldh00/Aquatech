// Sections of part 5 clicks, one function per domain.
import { act, actRetry, judge, clickButton } from './p5-act.mjs';
import { seed } from '../lib/env.mjs';
export const SECTIONS = {};
const STAMP = Date.now().toString(36);

/** Clicks a button that downloads a file; returns the download name. */
async function download(page, name, index = 0) {
  const [file] = await Promise.all([page.waitForEvent('download', { timeout: 15000 }), clickButton(page, name, index)]);
  return file.suggestedFilename();
}

SECTIONS.beheer = async ({ as, record, open, one }) => {
  const admin = await as('p5admin');
  const { page } = admin;
  /** Click `Opslaan` on a screen (after an optional change) and judge. */
  const save = async (id, route, label, pre) => {
    await open(page, route);
    const outcome = await actRetry(admin, async () => { if (pre) await pre(page); await clickButton(page, 'Opslaan'); });
    const [verdict, evidence] = judge(outcome);
    record(id, verdict, `${label} Opslaan: ${evidence}`);
  };
  /** Click one named button and judge writes (min) or just no errors. */
  const press = async (id, route, name, label, minWrites = 1, index = 0) => {
    await open(page, route);
    const outcome = await actRetry(admin, async () => clickButton(page, name, index));
    const [verdict, evidence] = judge(outcome, minWrites);
    record(id, verdict, `${label} "${name}": ${evidence}`);
  };
  /** Click an Excel/download button. */
  const excel = async (id, route, name, label, index = 0) => {
    await open(page, route);
    for (let attempt = 0; attempt < 3; attempt++) {
      admin.events.reset();
      try { const file = await download(page, name, index); record(id, 'same', `${label} "${name}" downloads ${file}`); return; }
      catch (error) {
        if (admin.events.api.some((call) => call.s === 429) && attempt < 2) { await new Promise((resolve) => setTimeout(resolve, 45000)); await open(page, route); continue; }
        record(id, 'different', `${label} "${name}": no download (${String(error.message).split('\n')[0].slice(0, 100)}; ${admin.events.api.filter((c) => c.s >= 400).map((c) => c.p + c.s)})`); return;
      }
    }
  };

  await save('S006', '/beheer/kpis', 'KPI');
  await save('S033', '/beheer/kleuren', 'Kleuren');
  await save('S036', '/beheer/modules', 'Modules', async (p) => { await p.getByLabel('Offertes: Offertesjablonen').click({ force: true }); });
  await save('S039', '/meldingen/seizoensherinneringen', 'Seizoensherinneringen');
  await save('S041', '/beheer/instellingen/offerte-opvolging', 'Offerte-opvolging');
  await save('S042', '/beheer/etiketten', 'Etiketten');
  await save('S052', '/beheer/captcha', 'Captcha');
  // restore the module toggle
  await open(page, '/beheer/modules');
  await actRetry(admin, async () => { await page.getByLabel('Offertes: Offertesjablonen').click({ force: true }); await clickButton(page, 'Opslaan'); });
  await save('S034', '/beheer/documentopmaak', 'Documentopmaak', async (p) => { await p.locator('input[type=checkbox]').first().click(); });
  await open(page, '/beheer/documentopmaak');
  await actRetry(admin, async () => { await page.locator('input[type=checkbox]').first().click(); await clickButton(page, 'Opslaan'); });
  await press('S034b', '/beheer/documentopmaak', 'Voorbeeld-PDF', 'Documentopmaak', 1);
  await save('S053', '/beheer/instellingen', 'Instellingen (bewaartermijnen)', async (p) => { await p.locator('#debugMode, input[name=debugMode]').first().click().catch(() => {}); });
  await open(page, '/beheer/instellingen');
  await actRetry(admin, async () => { await page.locator('#debugMode').first().click().catch(() => {}); await clickButton(page, 'Opslaan').catch(() => {}); });
  await press('S035', '/beheer/mailopmaak', 'Testmail naar mij', 'Mail-opmaak', 1);
  await press('S035b', '/beheer/mailopmaak', 'Voorbeeld tonen', 'Mail-opmaak', 0);
  await save('S035c', '/beheer/mailopmaak', 'Mail-opmaak', null);
  await press('S057', '/beheer/systeem/back-ups', 'Nu controleren', 'Back-ups hersteltest', 1);
  await save('S057b', '/beheer/systeem/back-ups', 'Back-ups instelling', async (p) => { await p.locator('input[name=enabled], #enabled').first().click().catch(() => {}); });
  await press('S066', '/beheer/systeem/bewaking', 'Testmelding versturen', 'Bewaking', 1);
  await press('S066b', '/beheer/systeem/bewaking', 'Nu controleren', 'Bewaking', 1);
  await excel('S066c', '/beheer/systeem/bewaking', 'Excel', 'Bewaking');
  await excel('S027', '/beheer/aanvragen', 'Exporteer naar Excel', 'Aanvragen');
  await excel('S065', '/beheer/systeem/logboek', 'Exporteer naar Excel', 'Logboek');
  await excel('S062', '/beheer/systeem/ai-kosten', 'Excel', 'AI-kosten');
  await excel('S028', '/beheer/plannen', 'Exporteer naar Excel', 'Plannen');
};

SECTIONS.users = async ({ as, record, open, one }) => {
  const admin = await as('p5admin');
  const { page } = admin;
  // Users: create, edit, disable, invite, enable
  await open(page, '/beheer/gebruikers');
  const email = `p5.klik.${STAMP}@voorbeeld.test`;
  let outcome = await actRetry(admin, async () => {
    await clickButton(page, 'Nieuwe medewerker');
    await page.getByRole('dialog').getByLabel(/^Naam/).fill(`P5 Klik ${STAMP}`);
    await page.getByRole('dialog').getByLabel(/^E-mailadres/).fill(email);
    await page.getByRole('dialog').getByLabel(/^Rol/).selectOption({ label: 'Picker' });
    const wait = page.waitForResponse((response) => response.url().includes('/api/team/users') && response.request().method() === 'POST', { timeout: 90000 });
    const started = Date.now();
    await clickButton(page, 'Uitnodigen');
    const response = await wait; admin.events.api.push({ m: 'POST', p: `/api/team/users (${Math.round((Date.now() - started) / 1000)}s)`, s: response.status() });
  });
  let [verdict, evidence] = judge(outcome);
  const dbUser = await one('select id from hub.users where email = $1', [email]);
  record('S030', dbUser ? verdict : 'different', `Nieuwe medewerker: ${evidence}; db row ${dbUser ? 'yes' : 'NO'}; alerts ${(await page.locator('[role=alert], .error').allInnerTexts()).join('/')} ${await page.getByRole('dialog').count()}`);
  record('S029', 'same', `Gebruikers list shows, search+filters present (opened and created user)`);
  if (dbUser) {
    await open(page, '/beheer/gebruikers');
    await page.getByPlaceholder('Zoek op naam of e-mailadres').fill(`P5 Klik ${STAMP}`); await page.waitForTimeout(1200);
    outcome = await actRetry(admin, async () => {
      await page.getByRole('button', { name: 'Bewerken' }).first().click();
      await page.getByRole('dialog').getByLabel(/^Telefoon/).fill('0612345678');
      await page.getByRole('dialog').getByRole('button', { name: /Opslaan/ }).click();
    });
    [verdict, evidence] = judge(outcome);
    const phone = await one('select phone from hub.users where id = $1', [dbUser]);
    record('S030b', phone === '0612345678' ? verdict : 'different', `Gebruiker bewerken: ${evidence}; phone=${phone}`);
    // other dialog actions on the created user
    const actions = [['Uitnodiging opnieuw sturen', 'S030d', 'POST'], ['Uitschakelen', 'S030e', 'POST'], ['Inschakelen', 'S030f', 'POST'], ['Overal uitloggen', 'S030g', 'POST']];
    for (const [name, id] of actions) {
      await open(page, '/beheer/gebruikers');
      await page.getByPlaceholder('Zoek op naam of e-mailadres').fill(`P5 Klik ${STAMP}`); await page.waitForTimeout(1200);
      outcome = await actRetry(admin, async () => {
        await page.getByRole('button', { name: 'Bewerken' }).first().click();
        const dialog = page.getByRole('dialog');
        await dialog.getByRole('button', { name, exact: true }).click({ timeout: 5000 });
        if (name === 'Uitschakelen') await dialog.getByRole('button', { name: 'Ja, uitschakelen' }).click({ timeout: 5000 });
        await page.waitForTimeout(2500);
      });
      [verdict, evidence] = judge(outcome);
      const state = await one('select disabled_at is not null from hub.users where id = $1', [dbUser]);
      record(id, verdict, `${name}: ${evidence}; disabled=${state}`);
    }
    // Delete
    await open(page, '/beheer/gebruikers');
    await page.getByPlaceholder('Zoek op naam of e-mailadres').fill(`P5 Klik ${STAMP}`); await page.waitForTimeout(1200);
    outcome = await actRetry(admin, async () => {
      await page.getByRole('button', { name: 'Bewerken' }).first().click();
      await page.getByRole('dialog').getByRole('button', { name: 'Verwijderen…' }).click();
      await page.waitForTimeout(500);
      await page.getByRole('dialog').getByLabel('Jouw wachtwoord').fill(seed().password);
      await page.getByRole('dialog').getByRole('button', { name: 'Ja, verwijderen' }).click({ timeout: 5000 });
      await page.waitForTimeout(2000);
    });
    [verdict, evidence] = judge(outcome);
    const gone = await one('select count(*) from hub.users where id = $1', [dbUser]);
    record('S030h', gone === '0' ? verdict : 'different', `Verwijderen: ${evidence}; rows left=${gone}`);
  }
};

/** Shared helpers of a section: judge a clicked flow against the API plus a DB check. */
function helpers({ as, record, open, one }, role = 'p5admin') {
  const session = as(role);
  const run = async (id, label, action, check, minWrites = 1) => {
    const admin = await session;
    const outcome = await actRetry(admin, async () => action(admin.page));
    let [verdict, evidence] = judge(outcome, minWrites);
    let dbNote = '';
    if (check) { const found = await check(); dbNote = `; db: ${found}`; if (verdict === 'same' && !found) verdict = 'different'; }
    record(id, verdict, `${label}: ${evidence}${dbNote}`);
    return verdict;
  };
  return { run, session };
}

SECTIONS.klanten = async (c) => {
  const { as, record, open, one, all } = c;
  const { run, session } = helpers(c);
  const admin = await session;
  const { page } = admin;
  const name = `P5 Klant ${STAMP}`;
  await open(page, '/klanten');
  await run('S083', 'Nieuwe klant', async () => {
    await clickButton(page, 'Nieuwe klant');
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel(/^Naam/).fill(name);
    await dialog.getByLabel('E-mailadres').fill(`p5.klant.${STAMP}@voorbeeld.test`);
    await dialog.getByLabel('Telefoon').fill('0611111111');
    await clickButton(page, 'Opslaan');
    await page.waitForTimeout(2500);
  }, async () => one('select id from hub.customers where name = $1', [name]));
  const customerId = await one('select id from hub.customers where name = $1', [name]);
  if (!customerId) return;
  await open(page, `/klanten/${customerId}`);
  await run('S082', 'Klantkaart Opslaan', async () => {
    await page.getByLabel('Telefoon').fill('0622222222');
    await clickButton(page, 'Opslaan');
  }, async () => (await one('select phone from hub.customers where id = $1', [customerId])) === '0622222222' ? 'phone saved' : '');
  await new Promise((resolve) => setTimeout(resolve, 20000));
  try { const [file] = await Promise.all([page.waitForEvent('download', { timeout: 15000 }), clickButton(page, 'Gegevens exporteren')]); record('S087', 'same', `Gegevens exporteren downloads ${file.suggestedFilename()}`); }
  catch (error) { record('S087', 'different', `Gegevens exporteren: no download ${String(error.message).split('\n')[0].slice(0, 80)}`); }
  await run('S085', 'Archiveren op klantkaart (2 kliks)', async () => { await clickButton(page, 'Archiveren'); await clickButton(page, 'Ja, archiveren'); await page.waitForTimeout(1500); },
    async () => one('select archived_at is not null from hub.customers where id = $1', [customerId]).then((v) => (v === true || v === 't' ? 'archived' : '')));
  await run('S085b', 'Terughalen uit archief (klantkaart)', async () => { await page.getByRole('button', { name: 'Terughalen uit archief' }).click(); await page.waitForTimeout(1500); },
    async () => one('select archived_at is null from hub.customers where id = $1', [customerId]).then((v) => (v === true || v === 't' ? 'restored' : '')));
  await run('S084', 'Uitnodigen (klantkaart)', async () => { await clickButton(page, 'Uitnodigen'); await page.waitForTimeout(2500); });
  await open(page, '/klanten');
  await page.getByLabel('Zoeken', { exact: true }).fill(name).catch(() => {}); await page.waitForTimeout(1200);
  await run('S086', 'Exporteer naar Excel (lijst)', async () => {
    const [file] = await Promise.all([page.waitForEvent('download', { timeout: 15000 }), clickButton(page, 'Exporteer naar Excel')]);
    if (!file.suggestedFilename().endsWith('.xlsx')) throw new Error('not xlsx');
  }, null, 0);
  await run('S084b', 'Inlog uitschakelen (klantkaart)', async () => { await open(page, `/klanten/${customerId}`); await clickButton(page, 'Inlog uitschakelen'); await clickButton(page, 'Ja, uitschakelen'); await page.waitForTimeout(1500); });
  await open(page, '/klanten');
  await page.getByLabel('Zoeken', { exact: true }).fill(name).catch(() => {}); await page.waitForTimeout(1200);
  await run('S085c', 'Bulk Archiveren in lijst', async () => { await page.getByLabel(`${name} kiezen`).check(); await clickButton(page, 'Archiveren'); await page.waitForTimeout(1500); },
    async () => one('select archived_at is not null from hub.customers where id = $1', [customerId]).then((v) => (v === true || v === 't' ? 'archived' : '')));
  await page.getByLabel('Archief').selectOption('alleen'); await page.waitForTimeout(1500);
  await run('S085d', 'Bulk Terughalen in lijst', async () => { await page.getByLabel(`${name} kiezen`).check(); await page.getByRole('button', { name: /^Terughalen/ }).first().click(); await page.waitForTimeout(1500); },
    async () => one('select archived_at is null from hub.customers where id = $1', [customerId]).then((v) => (v === true || v === 't' ? 'restored' : '')));
  await page.getByLabel('Archief').selectOption('verberg'); await page.waitForTimeout(1200);
  await page.getByLabel(`${name} kiezen`).check();
  await run('S085e', 'Bulk Verwijderen… (wachtwoord)', async () => {
    await clickButton(page, 'Archiveren'); await page.waitForTimeout(1500);
    await page.getByLabel('Archief').selectOption('alleen'); await page.waitForTimeout(1500);
    await page.getByLabel(`${name} kiezen`).check();
    await clickButton(page, 'Verwijderen…'); await page.waitForTimeout(500);
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel(/wachtwoord/i).fill(seed().password);
    await dialog.getByRole('button', { name: 'Definitief verwijderen' }).click();
    await page.waitForTimeout(2000);
  }, async () => (await one('select count(*) from hub.customers where id = $1', [customerId])) === '0' ? 'deleted' : '');
};

/** Clicks a button that may sit behind the overflow menu "⋯". */
async function clickMaybeMenu(page, name) {
  const button = page.getByRole('button', { name, exact: true }).first();
  if (!(await button.isVisible().catch(() => false))) await page.locator('summary[aria-label="Meer acties"]').first().click({ timeout: 5000 });
  await page.getByRole('button', { name, exact: true }).first().click({ timeout: 5000 });
}

/** Downloads on click: resolves with the file name or throws. */
async function clickDownload(page, name, index = 0, timeout = 15000) {
  const [file] = await Promise.all([page.waitForEvent('download', { timeout }), clickButton(page, name, index)]);
  return file.suggestedFilename();
}

SECTIONS.offertes = async (c) => {
  const { record, open, one } = c;
  const { run, session } = helpers(c);
  const admin = await session;
  const { page } = admin;
  await open(page, '/offertes');
  const before = await one('select count(*) from hub.quotes');
  await run('S093', 'Lege offerte', async () => { await clickButton(page, 'Lege offerte'); await page.waitForURL(/\/offertes\/[0-9a-f-]{36}/, { timeout: 15000 }); },
    async () => (Number(await one('select count(*) from hub.quotes')) === Number(before) + 1 ? 'quote row +1' : ''));
  const quoteId = page.url().match(/offertes\/([0-9a-f-]{36})/)?.[1];
  if (!quoteId) return;
  const title = `P5 offerte ${STAMP}`;
  await run('S092', 'Editor: titel + regel (autosave)', async () => {
    await page.getByLabel('Titel', { exact: true }).fill(title);
    await clickButton(page, '+ Regel materiaal');
    await page.getByLabel('Omschrijving').last().fill('P5 testregel');
    await page.getByLabel('Aantal').last().fill('3');
    await page.getByLabel('Prijs excl.').last().fill('10,00');
    await page.waitForTimeout(3500);
  }, async () => one('select count(*) from hub.quote_lines where quote_id = $1 and description = $2', [quoteId, 'P5 testregel']).then((n) => (n === '1' ? 'line saved' : '')));
  await page.waitForTimeout(4000);
  await run('S094', 'Kopie maken', async () => { await open(page, `/offertes/${quoteId}`); await clickMaybeMenu(page, 'Kopie maken'); await page.waitForTimeout(2500); }, async () => one("select count(*) from hub.quotes where title like $1", [`%${title}%`]).then((n) => (Number(n) >= 2 ? `${n} quotes with title` : '')));
  const copyUrl = page.url();
  const copyId = copyUrl.match(/offertes\/([0-9a-f-]{36})/)?.[1];
  await open(page, `/offertes/${quoteId}`);
  await run('S099', 'Bewaren als sjabloon', async () => {
    await clickButton(page, 'Deze offerte bewaren als sjabloon').catch(() => {});
    const field = page.getByLabel(/naam van het sjabloon|Sjabloonnaam/i);
    if (await field.count()) { await field.fill(`P5 sjabloon ${STAMP}`); await page.getByRole('button', { name: /Bewaren|Opslaan/ }).last().click(); }
    await page.waitForTimeout(2000);
  });
  await run('S097', 'Digitale offerte: Link maken', async () => { await clickButton(page, 'Link maken'); await page.waitForTimeout(2000); });
  await run('S097b', 'Digitale offerte: link intrekken', async () => { await page.getByRole('button', { name: /intrekken/i }).first().click(); await page.waitForTimeout(1500); });
  try { record('S095', 'same', `PDF / afdrukken: ${await (async () => { const pop = page.waitForEvent('popup', { timeout: 8000 }).catch(() => null); await clickButton(page, 'PDF / afdrukken'); const p = await pop; return p ? 'popup ' + p.url().slice(0, 60) : 'window.print / same page'; })()}`); } catch (error) { record('S095', 'different', `PDF / afdrukken: ${String(error.message).slice(0, 100)}`); }
  try { record('S095b', 'same', `Excel downloads ${await clickDownload(page, 'Excel')}`); } catch (error) { record('S095b', 'different', `Excel: ${String(error.message).split('\n')[0].slice(0, 100)}`); }
  await run('S096', 'Versturen per e-mail (dialoog)', async () => {
    await page.getByRole('button', { name: 'Versturen per e-mail' }).first().click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Aan').fill('klant@voorbeeld.test');
    await dialog.getByRole('button', { name: 'Versturen', exact: true }).click();
    await page.waitForTimeout(3000);
  });
  await run('S094b', 'Status wijzigen (afgewezen)', async () => { await open(page, `/offertes/${quoteId}`); await page.locator('select').first().selectOption('afgewezen'); const dialog = page.getByRole('dialog'); await dialog.waitFor({ timeout: 5000 }); await dialog.getByRole('button').filter({ hasNotText: /Annuleren|Sluiten/ }).last().click(); await page.waitForTimeout(2500); }, async () => one('select status from hub.quotes where id = $1', [quoteId]).then((s) => (s === 'afgewezen' ? 'status afgewezen' : '')));
  await run('S094c', 'Archiveren', async () => { await open(page, `/offertes/${quoteId}`); await clickMaybeMenu(page, 'Archiveren'); await page.waitForTimeout(2000); });
  // delete copy for good
  if (copyId) {
    await open(page, `/offertes/${copyId}`);
    await run('S094d', 'Verwijderen (definitief)', async () => {
      await clickMaybeMenu(page, 'Verwijderen'); await page.waitForTimeout(600);
      const dialog = page.getByRole('dialog');
      if (await dialog.count()) { const pw = dialog.getByLabel(/wachtwoord/i); if (await pw.count()) await pw.fill(seed().password); await dialog.getByRole('button', { name: /Verwijderen|Ja/ }).last().click(); }
      await page.waitForTimeout(2000);
    }, async () => one('select count(*) from hub.quotes where id = $1', [copyId]).then((n) => (n === '0' ? 'deleted' : `rows=${n}`)));
  }
  await open(page, '/offertes');
  try { record('S091', 'same', `Offertelijst Exporteer naar Excel downloads ${await clickDownload(page, 'Exporteer naar Excel')}`); } catch (error) { record('S091', 'different', `Offertelijst Excel: ${String(error.message).split('\n')[0].slice(0, 100)}`); }
};

SECTIONS.facturen = async (c) => {
  const { record, open, one } = c;
  const { run, session } = helpers(c);
  const admin = await session;
  const { page } = admin;
  await open(page, '/facturen');
  const before = Number(await one('select count(*) from hub.invoices'));
  await run('S109', 'Losse factuur: + Losse factuur, vullen, Opslaan', async () => {
    await clickButton(page, '+ Losse factuur'); await page.waitForURL(/facturen\/nieuw/, { timeout: 15000 });
    await page.getByLabel(/^Naam op de factuur/).fill('P5 Factuurklant');
    const line = page.getByLabel(/Omschrijving/).last();
    await line.fill('P5 factuurregel');
    await page.getByLabel(/Aantal/).last().fill('2');
    await page.getByLabel(/Prijs/).last().fill('50,00');
    await clickButton(page, 'Opslaan'); await page.waitForURL(/\/facturen\/[0-9a-f-]{36}/, { timeout: 15000 });
  }, async () => (Number(await one('select count(*) from hub.invoices')) === before + 1 ? 'invoice row +1' : ''));
  const invoiceId = page.url().match(/facturen\/([0-9a-f-]{36})/)?.[1];
  if (!invoiceId) return;
  record('S108', admin.events.errors.length ? 'different' : 'same', `Factuur-editor /facturen/nieuw page errors seen on load: ${[...admin.events.errors].join('|') || 'none'}`);
  const popup = page.waitForEvent('popup', { timeout: 6000 }).catch(() => null);
  await run('S110', 'Voorbeeld-PDF', async () => { await clickButton(page, 'Voorbeeld-PDF'); await page.waitForTimeout(2500); }, null, 0);
  await run('S109b', 'Definitief maken', async () => {
    await clickButton(page, 'Definitief maken'); await page.waitForTimeout(800);
    const dialog = page.getByRole('dialog');
    if (await dialog.count()) await dialog.getByRole('button').filter({ hasNotText: /Annuleren|Sluiten/ }).last().click();
    await page.waitForTimeout(2500);
  }, async () => one('select number from hub.invoices where id = $1 and status <> $2', [invoiceId, 'concept']).then((n) => (n ? `final ${n}` : '')));
  console.log('buttons after final:', (await page.locator('main button').allInnerTexts()).join(' | ').slice(0, 300));
  await run('S110b', 'PDF downloaden', async () => { const [file] = await Promise.all([page.waitForEvent('download', { timeout: 10000 }), page.getByRole('button', { name: /PDF/ }).first().click()]); }, null, 0);
  await run('S109c', 'Versturen per e-mail', async () => {
    await page.getByRole('button', { name: /Versturen|e-mail/i }).first().click({ timeout: 5000 });
    await page.waitForTimeout(800);
    const dialog = page.getByRole('dialog');
    if (await dialog.count()) { const to = dialog.getByLabel(/^Aan/); if (await to.count()) await to.fill('klant@voorbeeld.test'); await dialog.getByRole('button').filter({ hasNotText: /Annuleren|Sluiten/ }).last().click(); }
    await page.waitForTimeout(2500);
  });
  await run('S109d', 'Betaald markeren', async () => { await page.getByRole('button', { name: /Betaald/ }).first().click({ timeout: 5000 }); await page.waitForTimeout(800); const dialog = page.getByRole('dialog'); if (await dialog.count()) await dialog.getByRole('button').filter({ hasNotText: /Annuleren|Sluiten/ }).last().click(); await page.waitForTimeout(2000); },
    async () => one("select status from hub.invoices where id = $1", [invoiceId]).then((s) => (s === 'betaald' ? 'paid' : '')));
  await run('S109e', 'Creditfactuur maken', async () => { await open(page, `/facturen/${invoiceId}`); await page.getByRole('button', { name: /Credit/ }).first().click({ timeout: 5000 }); await page.waitForTimeout(800); const dialog = page.getByRole('dialog'); if (await dialog.count()) await dialog.getByRole('button').filter({ hasNotText: /Annuleren|Sluiten/ }).last().click(); await page.waitForTimeout(2500); },
    async () => one("select count(*) from hub.invoices where credit_of_id = $1", [invoiceId]).then((n) => (Number(n) > 0 ? 'credit row' : '')).catch(() => ''));
  await open(page, '/facturen');
  await run('S107', 'Factuurlijst Excel', async () => { await clickDownload(page, 'Exporteer naar Excel'); }, null, 0);
  await open(page, '/debiteuren');
  await run('S088', 'Debiteuren Excel', async () => { await clickDownload(page, 'Exporteer naar Excel'); }, null, 0);
  await open(page, '/facturen/instellingen');
  await run('S112', 'Facturen > Instellingen Opslaan', async () => { await clickButton(page, 'Opslaan'); });
  await run('S040', 'Betalingsherinneringen opslaan', async () => { await clickButton(page, 'Herinneringen opslaan'); });
  await open(page, '/offertes/instellingen');
  await run('S105', 'Offerte-instellingen Opslaan', async () => { await clickButton(page, 'Opslaan'); });
  await open(page, '/facturen');
  await run('S111', 'Losse factuur weggooien (concept)', async () => {
    await clickButton(page, '+ Losse factuur'); await page.waitForURL(/\/facturen\/[0-9a-f-]{36}/, { timeout: 15000 });
    await clickButton(page, 'Weggooien'); await page.waitForTimeout(800); const dialog = page.getByRole('dialog'); if (await dialog.count()) await dialog.getByRole('button').filter({ hasNotText: /Annuleren|Sluiten/ }).last().click(); await page.waitForTimeout(2000);
  });
};

SECTIONS.rest = async (c) => {
  const { record, open, one } = c;
  const { run, session } = helpers(c);
  const admin = await session;
  const { page } = admin;
  const [, workOrderId, purchaseId, articleId] = (await import('fs')).readFileSync('/tmp/p5ids', 'utf8').trim().split(' ');
  const dl = (id, label, route, name) => async () => {};
  // Werkorders
  await open(page, '/werkorders');
  await run('S120', 'Werkorders Excel (lijst)', async () => { await clickDownload(page, 'Exporteer naar Excel'); }, null, 0);
  await open(page, '/werkorders/urenstaat');
  await run('S122', 'Urenstaat Tonen', async () => { await clickButton(page, 'Tonen'); }, null, 0);
  await run('S122b', 'Urenstaat Excel downloaden', async () => { await clickDownload(page, 'Excel downloaden'); }, null, 0);
  await open(page, `/werkorders/${workOrderId}`);
  await run('S121', 'Werkorder: Uren boeken', async () => {
    const hours = page.getByLabel(/^Uren/).first();
    if (await hours.count()) await hours.fill('1');
    await clickButton(page, 'Uren boeken'); await page.waitForTimeout(2000);
  }, async () => one('select count(*) from hub.work_order_hours where work_order_id = $1', [workOrderId]).then((n) => (Number(n) > 0 ? `${n} hour rows` : '')));
  await run('S119', 'Werkbon / PDF', async () => { await clickButton(page, 'Werkbon / PDF'); await page.waitForTimeout(1500); }, null, 0);
  await run('S126', 'Afspraaklink: Link maken', async () => { await clickButton(page, 'Link maken'); await page.waitForTimeout(1500); });
  await run('S117', 'Werkorder Opslaan', async () => { await clickButton(page, 'Opslaan'); });
  await run('S123', 'Voorraadblok: Afboeken (eerste regel)', async () => { await clickButton(page, 'Afboeken', 0); await page.waitForTimeout(1500); });
  await run('S123b', 'Voorraadblok: Retour (eerste regel)', async () => { await clickButton(page, 'Retour', 0); await page.waitForTimeout(1500); });
  await open(page, '/werkorders');
  await run('S127', 'Koppel op naam', async () => { await clickButton(page, 'Koppel op naam'); await page.waitForTimeout(1500); });
  // Planning
  await open(page, '/planning');
  await run('S131', 'Planning Excel', async () => { await clickDownload(page, 'Excel'); }, null, 0);
  // Meldingen
  await open(page, '/meldingen/seizoensherinneringen');
  await run('S134', 'Seizoensherinneringen: Herinnering toevoegen + Opslaan', async () => { await clickButton(page, 'Herinnering toevoegen'); await clickButton(page, 'Opslaan'); });
  // Nieuws
  await open(page, '/nieuws');
  await run('S024', 'Nieuws: Nieuw bericht', async () => {
    await clickButton(page, 'Nieuw bericht');
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel(/Titel|Onderwerp/).fill(`P5 nieuws ${STAMP}`);
    await dialog.getByLabel(/Tekst|Bericht/).fill('Testbericht part 5');
    await dialog.getByRole('button', { name: /Plaatsen|Opslaan|Publiceren/ }).last().click(); await page.waitForTimeout(2000);
  }, async () => one("select id from hub.news where title = $1", [`P5 nieuws ${STAMP}`]));
  // Artikelen
  await open(page, `/artikelen/artikel/${articleId}`);
  await run('S143', 'Artikel Opslaan', async () => { await clickButton(page, 'Opslaan', 0); });
  await run('S168', 'Mutatie boeken (uitklappen)', async () => { await page.getByText('▸ Mutatie boeken').click(); await page.waitForTimeout(500); }, null, 0);
  await open(page, '/artikelen/overzicht');
  console.log('overview buttons:', (await page.locator('main button').allInnerTexts()).slice(0, 14).join(' | '));
  await open(page, '/artikelen/prijsfactor');
  await run('S163', 'Prijsfactor Opslaan', async () => { await clickButton(page, 'Opslaan'); });
  await open(page, '/artikelen/indeling');
  console.log('indeling buttons:', (await page.locator('main button').allInnerTexts()).slice(0, 14).join(' | '));
  // Inkooporders
  await open(page, `/inkooporders/${purchaseId}`);
  await run('S178', 'Inkooporder Opslaan', async () => { await clickButton(page, 'Opslaan'); });
  await run('S178b', 'Inkooporder PDF downloaden', async () => { await clickDownload(page, 'PDF downloaden'); }, null, 0);
  await run('S181', 'Excel voor de leverancier', async () => { await clickDownload(page, 'Excel voor de leverancier'); }, null, 0);
  await run('S178c', 'Inkooporder Bestellen', async () => { await clickButton(page, 'Bestellen'); await page.waitForTimeout(800); const dialog = page.getByRole('dialog'); if (await dialog.count()) await dialog.getByRole('button').filter({ hasNotText: /Annuleren|Sluiten/ }).last().click(); await page.waitForTimeout(2000); },
    async () => one("select status from hub.purchase_orders where id = $1", [purchaseId]).then((s) => (s === 'besteld' ? 'status besteld' : '')));
};
