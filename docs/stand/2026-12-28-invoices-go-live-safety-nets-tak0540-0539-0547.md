# Invoices paid on time, ready for go-live, safety nets (TAK-0540, TAK-0539, TAK-0547)

**Done**
- TAK-0540: V-009, V-015, V-018, V-054, V-055.
- TAK-0539: V-017, V-019, V-036, V-038, V-039, V-049, V-050, V-116.
- TAK-0547: V-021, V-022, V-043, V-044, V-047, V-127. V-020 (daily package check) is a separate PR, because it changes a workflow.

**Choices**
- V-009: an invoice given on paper counts as delivered through its own checkbox. The first reminder comes at the earliest three days after the invoice reached the customer.
- V-015: the filter for orders that wait for payment is part of the sales order work of TAK-0541/TAK-0544; here only the reminder.
- V-049: no second restore rehearsal in CI. The weekly test at home (0022) and the recovery (0009) now share one function for replaying WAL, so the test proves the real steps.
- V-116: only `queue` and `scheduler` stop before the containers are replaced; the screen shows the measured seconds.
- V-047 found personal data that stayed after erasing: own price agreements, the username, the note at a refund and two carrier texts. Fixed here.

**Not done**
- The reference gardens do not check the markup on material; the price factor has its own tests.

**Work for the owner**
- Run the fixed command on the Proxmox host (task 045) and on the VPS (task 012).
- Once: put the app key from the vault on the Docker VM at home with `0022-hersteltest-proxmox.sh --app-sleutel-zetten`.
- Compare both fingerprints on Back-ups > Overzicht with the vault, then every half year (docs/sleutelbeleid.md).
- For the daily package check: the token `RELEASE_PUSH_TOKEN` needs "Pull requests: write".
