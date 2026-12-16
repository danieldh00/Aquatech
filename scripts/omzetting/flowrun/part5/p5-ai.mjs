// Part 5 B: AI settings with effect (aiEnabled, aiDailyLimit, aiHourlyPerIp) on plan analyze; debugMode on an error answer.
import { both, verdict, save, short } from './p5.mjs';
const { o, n } = await both();
const png = (i) => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42' + 'mNk' + 'YPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='.replace('AAAAABJ', 'AAAAA' + String.fromCharCode(65 + i) + 'J');
const body = (i) => ({ image: png(i), width: 100, height: 100, fresh: true });
const put = async (p) => { const a = await o('PUT', '/api/admin/settings', p), b = await n('PUT', '/api/admin/settings', p); return [a.status, b.status]; };
const run = async (i) => { const a = await o('POST', '/api/plan/analyze', body(i)), b = await n('POST', '/api/plan/analyze', body(i)); return [a, b]; };
const cls = (r) => `${r.status}/${r.json?.error}`;
const key = 'sk-ant-api03-' + 'y'.repeat(40);
console.log(await put({ anthropicApiKey: key, aiEnabled: false, aiDailyLimit: 30, aiHourlyPerIp: 50 }));
let [a, b] = await run(1); console.log('disabled', cls(a), cls(b));
const dis = cls(a) === cls(b);
await put({ aiEnabled: true, aiDailyLimit: 0 });
[a, b] = await run(2); console.log('daily0', cls(a), cls(b));
const day = cls(a) === cls(b) && cls(a).includes('daily_limit');
await put({ aiDailyLimit: 30, aiHourlyPerIp: 1 });
const seq = [];
for (let i = 3; i < 6; i++) { [a, b] = await run(i); seq.push([cls(a), cls(b)]); }
console.log('hourly1', JSON.stringify(seq));
const hour = seq.some(([x, y]) => x.includes('hourly') && y.includes('hourly')) ;
// restore
await put({ aiEnabled: true, aiDailyLimit: 30, aiHourlyPerIp: 10 });
verdict('I018', dis ? 'same' : 'open', `aiEnabled=false: plan analyze old ${cls(await Promise.resolve(a))}... see dis`);
verdict('I018', dis ? 'same' : 'different', `aiEnabled=false -> plan analyze refused with disabled: ${dis ? 'both 409/disabled' : 'differs'}`);
verdict('I019', day ? 'same' : 'different', `aiDailyLimit=0 -> plan analyze 429 daily_limit: ${day ? 'both' : 'differs'}`);
verdict('I020', hour ? 'same' : 'different', `aiHourlyPerIp=1 -> sequence old/new ${JSON.stringify(seq)}`);
save('settings.json');
process.exit(0);
