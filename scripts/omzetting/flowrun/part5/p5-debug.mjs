// Part 5 F: debugMode effect on error answers (as beheerder and as klant), retention commands exist in the new schedule.
import { both, verdict, save, short } from './p5.mjs';
import { oldAs, newAs } from '../lib/login.mjs';
const { o, n } = await both();
const ko = await oldAs('klant1'), kn = await newAs('klant1');
const probe = async (label) => {
  const out = {};
  for (const [who, c, path] of [['old-admin', o, '/api/quotes/00000000-0000-4000-8000-000000000001'], ['new-admin', n, '/api/quotes/00000000-0000-4000-8000-000000000001'], ['old-admin-422', o, null], ['new-admin-422', n, null]]) {
    let r;
    if (path) r = await c('GET', path);
    else if (who.startsWith('old')) r = await c('PUT', '/api/admin/settings', { aiDailyLimit: 'x' });
    else r = await c('PUT', '/api/admin/settings', { aiDailyLimit: 'x' });
    out[who] = { s: r.status, debug: !!r.json?.debug, hdr: r.headers?.get?.('x-aquatech-debug') ?? null };
  }
  const rk = await ko.call('GET', '/api/quotes/00000000-0000-4000-8000-000000000001'), rkn = await kn.call('GET', '/api/quotes/00000000-0000-4000-8000-000000000001');
  out.klant = { old: [rk.status, !!rk.json?.debug], new: [rkn.status, !!rkn.json?.debug] };
  console.log(label, JSON.stringify(out));
  return out;
};
await o('PUT', '/api/admin/settings', { debugMode: true }); await n('PUT', '/api/admin/settings', { debugMode: true });
const on = await probe('debug ON');
await o('PUT', '/api/admin/settings', { debugMode: false }); await n('PUT', '/api/admin/settings', { debugMode: false });
const off = await probe('debug OFF');
const effOld = on['old-admin'].debug && !off['old-admin'].debug;
const effNew = on['new-admin'].debug || on['new-admin-422'].debug;
verdict('I030', effOld && effNew && !off['new-admin'].debug && !off['new-admin-422'].debug && !on.klant.new[1] ? 'same' : effOld && !effNew ? 'different' : 'present', `debugMode: old admin error answer has debug block ON ${on['old-admin'].debug} OFF ${off['old-admin'].debug}; new 404 ON ${on['new-admin'].debug}, 422 ON ${on['new-admin-422'].debug}, OFF ${off['new-admin'].debug}/${off['new-admin-422'].debug}; klant never ${on.klant.old[1]}/${on.klant.new[1]}`);
save('settings.json'); process.exit(0);
