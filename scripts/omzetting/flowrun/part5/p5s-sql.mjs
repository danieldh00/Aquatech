import { all, close } from '../lib/db.mjs';
const q = process.argv[2];
console.log(JSON.stringify(await all(q), null, 0).slice(0, 3000));
await close();
