# WordPress shop: memory for the 8 GB server (Melding: TAK-0636)

- WordPress keeps 2600 MB and 8 workers: the sum for the whole server has no room for more, and it would not help. The sum is in `docs/vps-wordpress-shop.md`, "Memory".
- The database was still sized for 4 GB. From 8 GB: buffer pool 512 MB (128), limit 1024 MB (448). On a full server the kernel now stops a worker of WordPress before the database.
- `--installeren` replaces the database itself when its settings change, behind the maintenance page of WordPress. Before, that took `--stoppen`.
- Tested in the sandbox with real containers and visits all the time: 13 seconds of maintenance page (503), no other error; pages from the cache went on. Also a database that does not start, a run that is cut off, and a second run that changes nothing.
- Not known yet: the size of the tables of the real shop. `--installeren` shows it in the line "database: ...".
- Owner: servertaak 0024 with `--installeren` on the VPS, at a quiet moment.
