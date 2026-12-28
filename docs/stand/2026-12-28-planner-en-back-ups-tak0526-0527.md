# Planner, backups and updates (TAK-0526, TAK-0527, audit of 2026-12-27)

**Done**
- TAK-0526: D-011, D-012, D-028, D-046, D-085, D-087, D-088, D-089, D-090, D-119, D-120, D-121, D-263.
- TAK-0527: D-013, D-095, D-096, D-122, D-123, D-124, D-125, D-126, D-130, D-131, D-153, D-271.

**Choices**
- D-122: the alias `throttle` points to `OwnThrottle`; a limit without a name counts per route, so no routes file changed.
- D-095 is a runbook step: the app cannot know that a server was rebuilt, and guessing could throw away good WAL.
- D-012: the planner link of the webshop opens `?tekenen` for everybody, as the webshop has its own session. The drawing of a colleague comes along once he signs in to the app.
- D-046: with own articles of which the planner knows none, the design is still made and every part is reported as missing.
- D-121: the run time uses the total flow over the area the heads serve, not the average of the heads.
- D-271: the rules reject instead of drop, so tools in the CI machine fall back to IPv4 at once.

**Not done**
- The area in the list of plans is still the whole lawn, without obstacles taken off.
- The sales order card does not show `mail_error` of a transport order yet; that file is in another open PR.

**Work for the owner**
- Run the fixed command on the Proxmox host (task 044) and on the VPS (task 010). The first update after it still takes two minutes, later ones do not.
- Only when the CI machine on the Proxmox host still exists: `0012 --bijwerken`.
