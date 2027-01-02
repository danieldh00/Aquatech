# Old order documents counted in the server check (Melding: TAK-0695)

- Built: servertaak 0025 prints `oude orderbestanden: 3 van 3 overgezet`. Red with the order numbers when a row of `purchase_order_documents` has no identical copy in `stock_files`, and red when
  the count fails. No line once the old table is gone.
- Tested: `ops/servertaken/tests/0025.test.sh`, and the queries on a real PostgreSQL (no table, empty, all copied, damaged, missing, no `stock_files`).
- Not tested: the real servers. That follows after the release, because the check on the VPS only runs from `master`.
- A copy that somebody deleted on purpose later also counts as missing; a person judges that.
