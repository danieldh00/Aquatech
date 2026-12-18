// Part 5 D4: dashboardKpis, quoteFollowUp, paymentReminders, seasonReminders, mailLayout: change, read back, bad input, preview where there is one.
import { both, verdict, save, short } from './p5.mjs';
const { o, n } = await both();
const oget = async (k) => (await o('GET', '/api/admin/settings')).json.settings[k].value;
// dashboardKpis
const oK = await oget('dashboardKpis'), nK = (await n('GET', '/api/admin/dashboard-kpis')).json;
const ok2 = { ...oK, period: 'jaar', items: oK.items.map((i) => (i.key === 'werkorders_open' ? { ...i, enabled: true } : i)) };
const nk2 = { period: 'jaar', items: nK.items.map((i) => ({ key: i.key, enabled: i.key === 'werkorders_open' ? true : i.enabled })) };
const k1 = await o('PUT', '/api/admin/settings', { dashboardKpis: ok2 }), k2 = await n('PUT', '/api/admin/dashboard-kpis', nk2);
const kr1 = await oget('dashboardKpis'), kr2 = (await n('GET', '/api/admin/dashboard-kpis')).json;
const kb1 = await o('PUT', '/api/admin/settings', { dashboardKpis: { ...oK, period: 'eeuw' } }), kb2 = await n('PUT', '/api/admin/dashboard-kpis', { ...nk2, period: 'eeuw' });
const kr1b = await oget('dashboardKpis');
const effO = (await o('GET', '/api/kpis')).json, effN = (await n('GET', '/api/dashboard/kpis')).json ?? (await n('GET', '/api/kpis')).json;
const keysO = JSON.stringify(effO).match(/werkorders_open/g)?.length ?? 0, keysN = JSON.stringify(effN).match(/werkorders_open/g)?.length ?? 0;
console.log('kpis', k1.status, k2.status, kr1.period, kr2.period, kr1.items.find((i) => i.key === 'werkorders_open').enabled, kr2.items.find((i) => i.key === 'werkorders_open').enabled, 'bad period', kb1.status, kb2.status, 'old stored', kr1b.period, 'kpi route has tile', keysO, keysN, short(effO).slice(0, 100), short(effN).slice(0, 100));
verdict('I065', k1.status === 200 && k2.status === 200 && kr1.period === 'jaar' && kr2.period === 'jaar' && keysO > 0 && keysN > 0 ? 'same' : 'present', `dashboardKpis: period jaar + werkorders_open on saved on both; KPI answer includes tile old ${keysO} new ${keysN}; bad period old ${kb1.status}(${kr1b.period}) new ${kb2.status}`);
await o('PUT', '/api/admin/settings', { dashboardKpis: oK }); await n('PUT', '/api/admin/dashboard-kpis', { period: nK.period ?? 'maand', items: nK.items.map((i) => ({ key: i.key, enabled: i.enabled })) });
// quoteFollowUp
const f1 = await o('PUT', '/api/admin/settings', { quoteFollowUp: { enabled: false, afterDays: 10, maxReminders: 2 } });
const nF = (await n('GET', '/api/admin/quote-follow-up')).json;
const f2 = await n('PUT', '/api/admin/quote-follow-up', { enabled: nF.enabled, after_days: 10, max_reminders: 2 });
const fr1 = await oget('quoteFollowUp'), fr2 = (await n('GET', '/api/admin/quote-follow-up')).json;
const fb1 = await o('PUT', '/api/admin/settings', { quoteFollowUp: { enabled: true, afterDays: 0, maxReminders: 99 } }), fb2 = await n('PUT', '/api/admin/quote-follow-up', { enabled: true, after_days: 0, max_reminders: 99 });
const fr1b = await oget('quoteFollowUp');
console.log('followup', f1.status, f2.status, short(fr1), short(fr2).slice(0, 120), 'bad', fb1.status, fb2.status, 'old stored', short(fr1b));
verdict('I059', f1.status === 200 && f2.status === 200 && fr1.afterDays === 10 && fr2.after_days === 10 && fr1.maxReminders === 2 && fr2.max_reminders === 2 ? 'present' : 'different', `quoteFollowUp: days 10 / max 2 read back on both; out of range old ${fb1.status}${fb1.status < 300 ? '(clamped ' + JSON.stringify(fr1b) + ')' : ''} new ${fb2.status}. Mail sending job not run (needs mail)`);
await o('PUT', '/api/admin/settings', { quoteFollowUp: { enabled: false, afterDays: 7, maxReminders: 1 } }); await n('PUT', '/api/admin/quote-follow-up', { enabled: nF.enabled, after_days: 7, max_reminders: 1 });
// paymentReminders
const oP = await oget('paymentReminders'), nP = (await n('GET', '/api/invoices/reminders/settings')).json;
const op2 = { ...oP, stopAfterDays: 60, steps: oP.steps.map((s) => (s.key === 'herinnering' ? { ...s, days: 9 } : s)) };
const np2 = { stop_after_days: 60, steps: nP.steps.map((s) => (s.key === 'herinnering' ? { ...s, days: 9 } : s)) };
const p1 = await o('PUT', '/api/admin/settings', { paymentReminders: op2 }), p2 = await n('PUT', '/api/invoices/reminders/settings', np2);
const pr1 = await oget('paymentReminders'), pr2 = (await n('GET', '/api/invoices/reminders/settings')).json;
const pb1 = await o('PUT', '/api/admin/settings', { paymentReminders: { ...oP, stopAfterDays: 9999 } }), pb2 = await n('PUT', '/api/invoices/reminders/settings', { ...np2, stop_after_days: 9999 });
const pr1b = await oget('paymentReminders');
console.log('payrem', p1.status, p2.status, pr1.stopAfterDays, pr2.stop_after_days, pr1.steps[0].days, pr2.steps[0].days, 'bad', pb1.status, pb2.status, 'old stored', pr1b.stopAfterDays, short(p2.json?.errors));
verdict('I058', p1.status === 200 && p2.status === 200 && pr1.steps[0].days === 9 && pr2.steps[0].days === 9 && pr1.stopAfterDays === 60 && pr2.stop_after_days === 60 ? 'present' : 'different', `paymentReminders: stop after 60 days + herinnering step 9 days read back on both; 9999 days old ${pb1.status}(stored ${pr1b.stopAfterDays}) new ${pb2.status}. Job run not triggered (needs invoices past due + mail)`);
await o('PUT', '/api/admin/settings', { paymentReminders: oP }); await n('PUT', '/api/invoices/reminders/settings', { stop_after_days: nP.stop_after_days, steps: nP.steps });
// seasonReminders
const oS = await oget('seasonReminders'), nS = (await n('GET', '/api/admin/season-reminders')).json;
const os2 = { ...oS, items: oS.items.map((i) => (i.key === 'voorjaar' ? { ...i, month: 4, day: 2, title: 'Pariteit voorjaar' } : i)) };
const ns2 = { ...nS, items: nS.items.map((i) => (i.key === 'voorjaar' ? { ...i, month: 4, day: 2, title: 'Pariteit voorjaar' } : i)) };
const s1 = await o('PUT', '/api/admin/settings', { seasonReminders: os2 }), s2 = await n('PUT', '/api/admin/season-reminders', ns2);
const sr1 = (await oget('seasonReminders')).items.find((i) => i.key === 'voorjaar'), sr2 = (await n('GET', '/api/admin/season-reminders')).json.items.find((i) => i.key === 'voorjaar');
const sb1 = await o('PUT', '/api/admin/settings', { seasonReminders: { ...oS, items: [{ key: 'x', title: 'x', month: 13, day: 40, text: 'x' }] } }), sb2 = await n('PUT', '/api/admin/season-reminders', { ...nS, items: [{ key: 'x', title: 'x', month: 13, day: 40, text: 'x' }] });
const sr1b = (await oget('seasonReminders')).items;
console.log('season', s1.status, s2.status, short(sr1).slice(0, 80), short(sr2).slice(0, 80), 'bad', sb1.status, sb2.status, 'old stored', short(sr1b).slice(0, 100));
verdict('I057', s1.status === 200 && s2.status === 200 && sr1.month === 4 && sr2.month === 4 && sr1.title === 'Pariteit voorjaar' && sr2.title === 'Pariteit voorjaar' ? 'present' : 'different', `seasonReminders: item date 2 april + title read back on both; month 13 old ${sb1.status}(stored ${sr1b.length} items) new ${sb2.status}. Mailing job not triggered`);
await o('PUT', '/api/admin/settings', { seasonReminders: oS }); await n('PUT', '/api/admin/season-reminders', nS);
// mailLayout
const oM = (await o('GET', '/api/admin/mail-layout')).json, nM = (await n('GET', '/api/admin/mail-layout')).json;
const mod = { footerText: 'PARITEITMAILVOET', headerColor: '#334455', logoMode: 'none' };
const m1 = await o('PUT', '/api/admin/mail-layout', { layout: { ...oM.layout, ...mod } }), m2 = await n('PUT', '/api/admin/mail-layout', { ...nM.data, ...mod });
const mr1 = (await o('GET', '/api/admin/mail-layout')).json.layout, mr2 = (await n('GET', '/api/admin/mail-layout')).json.data;
const mb1 = await o('PUT', '/api/admin/mail-layout', { layout: { ...oM.layout, headerColor: 'rood' } }), mb2 = await n('PUT', '/api/admin/mail-layout', { ...nM.data, headerColor: 'rood' });
const pv1 = await o('POST', '/api/admin/mail-layout/preview', { layout: { ...oM.layout, ...mod }, type: oM.types[0].key }), pv2 = await n('POST', '/api/admin/mail-layout/preview', { ...nM.data, ...mod });
const t1 = pv1.buf.toString(), t2 = pv2.buf.toString();
console.log('maillayout', m1.status, m2.status, mr1.footerText, mr2.footerText, 'bad', mb1.status, mb2.status, 'preview', pv1.status, pv2.status, t1.includes('PARITEITMAILVOET'), t2.includes('PARITEITMAILVOET'), t1.includes('334455'), t2.includes('334455'), short(pv2.json).slice(0, 150));
verdict('I061', m1.status === 200 && m2.status === 200 && mr1.footerText === mr2.footerText && mb1.status >= 400 && mb2.status >= 400 ? 'same' : 'present', `mailLayout: footer text + header colour saved, read back; invalid colour old ${mb1.status} new ${mb2.status}; preview shows footer old ${t1.includes('PARITEITMAILVOET')} new ${t2.includes('PARITEITMAILVOET')} (preview status ${pv1.status}/${pv2.status})`);
await o('PUT', '/api/admin/mail-layout', { layout: oM.layout }); await n('PUT', '/api/admin/mail-layout', nM.data);
save('settings.json'); process.exit(0);
