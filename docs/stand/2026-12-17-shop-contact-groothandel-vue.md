# Status: contact + groothandel in Vue SSR (TAK-0171)

- Done: view models, Vue pages, Laravel controllers/routes/switches, nginx locations, smoke checks, inventory (562 rows, 254 proven = 45.2%), tests (hub, vitest 28 scenarios, Laravel 14).
- Measured (sandbox): 0 px on 6 pairs (contact 4, wholesale 2) on real and /test/ addresses; Lighthouse equal (contact 100/96/100/66, wholesale 100/97/100/66); TTFB old 6.1/9.6 ms vs new 19.8/24.2 ms.
- /btw/ is no page (VIES JSON + redirect), stays old.
- Next: checkout (/afrekenen), /bestelling/:id (+betalen), planner links.
