import { all, close } from '../lib/db.mjs';
for (const [s,t] of process.argv.slice(2).map(x=>x.split('.'))) {
 const r = await all("select column_name from information_schema.columns where table_schema=$1 and table_name=$2 order by ordinal_position",[s,t]);
 console.log(s+'.'+t, r.map(x=>x.column_name).join(','));
}
await close();
