// Debug: run a snippet of playwright code against a route as a role. args: role route "js body using page, events"
import { chromium, pageAs, open } from './p5-lib.mjs';
const [role, route, body] = process.argv.slice(2);
const browser = await chromium.launch();
const { page, events } = await pageAs(browser, role);
await open(page, route);
events.reset();
const fn = new (Object.getPrototypeOf(async function(){}).constructor)('page', 'events', body);
try { console.log(JSON.stringify(await fn(page, events), null, 1)); } catch (e) { console.log('ERR', String(e.message).slice(0, 400)); }
console.log(JSON.stringify(events.api.filter(c => c.m !== 'GET' || c.s >= 400)), events.errors);
await browser.close();
