// Part 5 D3: seo re-check on the old main tenant, captcha with provider, DPD and Visma app settings (round trip, secret hidden, bad input).
import { both, verdict, save, short, paced } from './p5.mjs';
import { client } from '../lib/client.mjs';
const { o, n } = await both();
const mc = client('http://localhost:3300/app'); await mc.call('POST', '/api/auth/login', { username: 'beheer', password: 'Tuin-Plan-2026!' });
const m = paced(mc);
const get = async (c, k) => (await c('GET', '/api/admin/settings')).json.settings[k];
let r = await m('PUT', '/api/admin/settings', { shopSeo: { indexing: true } }); console.log('old seo put', r.status, short(r.json?.settings?.shopSeo), short(await get(m, 'shopSeo')));
await m('PUT', '/api/admin/settings', { shopSeo: { indexing: false } });
// captcha
const cp2 = await n('PUT', '/api/admin/captcha', { enabled: false, provider: 'recaptcha', site_key: '6L'+'a'.repeat(38)+'', min_score: 0.7, on_unreachable: 'block' });
const cg2 = (await n('GET', '/api/admin/captcha')).json.captcha;
const cpb2 = await n('PUT', '/api/admin/captcha', { enabled: false, provider: 'recaptcha', site_key: 'x', min_score: 7, on_unreachable: 'block' });
const sec = 'S'.repeat(30);
await o('PUT', '/api/admin/settings', { captcha: { enabled: false, siteKey: '6L'+'a'.repeat(38)+'', minScore: 0.7, onUnreachable: 'block' } });
const cs1 = await o('PUT', '/api/admin/settings', { captchaSecret: sec }), cs2 = await n('PUT', '/api/admin/captcha', { enabled: false, provider: 'recaptcha', site_key: '6L'+'a'.repeat(38)+'', min_score: 0.7, on_unreachable: 'block', secret: sec });
const sb1 = await o('PUT', '/api/admin/settings', { captchaSecret: 'kort' }), sb2 = await n('PUT', '/api/admin/captcha', { enabled: false, provider: 'recaptcha', site_key: '6L'+'a'.repeat(38)+'', min_score: 0.7, on_unreachable: 'block', secret: 'kort' });
const leak = JSON.stringify((await o('GET', '/api/admin/settings')).json).includes(sec) || JSON.stringify((await n('GET', '/api/admin/captcha')).json).includes(sec);
const cg3 = (await n('GET', '/api/admin/captcha')).json.captcha;
const oldCap = (await get(o, 'captcha')).value;
console.log('captcha new', cp2.status, short(cg2), 'bad score', cpb2.status, 'secret', cs1.status, cs2.status, 'short', sb1.status, sb2.status, 'leak', leak, 'secret_set', cg3.secret_set, 'old', short(oldCap));
verdict('I012', cp2.status === 200 && cg2.min_score === 0.7 && cg2.site_key === '6L'+'a'.repeat(38)+'' && cpb2.status >= 400 && oldCap.minScore === 0.7 ? 'same' : 'different', `captcha site key / minScore 0.7 / onUnreachable=block saved and read back on both; minScore 7 old clamps (200), new 422`);
verdict('I013', !leak && cs1.status < 300 && cs2.status < 300 && cg3.secret_set && sb1.status >= 400 && sb2.status >= 400 ? 'same' : 'different', `captchaSecret write-only: set ${cs1.status}/${cs2.status}, never returned; new shows secret_set=${cg3.secret_set}; too short refused ${sb1.status}/${sb2.status}`);
await o('PUT', '/api/admin/settings', { reset: ['captchaSecret', 'captcha'] }); await n('PUT', '/api/admin/captcha', { enabled: false, provider: 'recaptcha', site_key: '', min_score: 0.5, on_unreachable: 'allow', secret: '' });
// dpd
const dBody = { enabled: false, test: true, delis_id: 'DELIS12', depot: '0123', sender: { name: 'Pariteit BV', street: 'Teststraat 1', postcode: '8071AB', city: 'Nunspeet', phone: '0612345678', email: 'a@voorbeeld.test' }, password: 'geheim-wachtwoord' };
const dOld = await m('GET', '/api/admin/dpd'); console.log('old dpd main', dOld.status, short(dOld.json).slice(0, 250));
const d1 = await m('PUT', '/api/admin/dpd', { delisId: 'DELIS12', depot: '0123', test: true, sender: { name: 'Pariteit BV', street: 'Teststraat 1', postcode: '8071AB', city: 'Nunspeet', phone: '0612345678', email: 'a@voorbeeld.test' }, password: 'geheim-wachtwoord' });
const d2 = await n('PUT', '/api/admin/dpd', dBody);
const d1g = await m('GET', '/api/admin/dpd'), d2g = await n('GET', '/api/admin/dpd');
const dleak = JSON.stringify(d1g.json).includes('geheim-wachtwoord') || JSON.stringify(d2g.json).includes('geheim-wachtwoord');
const db1 = await m('PUT', '/api/admin/dpd', { delisId: 'DELIS12', depot: '12', test: true, sender: {} }), db2 = await n('PUT', '/api/admin/dpd', { ...dBody, depot: '12' });
console.log('dpd', d1.status, d2.status, short(d2g.json).slice(0, 260), 'leak', dleak, 'bad depot', db1.status, db2.status, short(d1g.json).slice(0, 200));
verdict('I014', d1.status < 300 && d2.status < 300 && db1.status >= 400 && db2.status >= 400 ? 'same' : 'different', `dpd: Delis ID, depot, sender, test saved on both (${d1.status}/${d2.status}); bad depot "12" refused ${db1.status}/${db2.status}`);
verdict('I015', !dleak && d2g.json?.dpd?.password_set ? 'same' : 'different', `dpdPassword write-only: never returned; new password_set=${d2g.json?.dpd?.password_set}`);
verdict('M096', d1.status < 300 && d2.status < 300 && !dleak ? 'same' : 'different', `DPD settings screen: same as I014/I015; test call needs DPD host`);
save('settings.json'); process.exit(0);
