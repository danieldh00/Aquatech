---
titel: Meer geheugen voor achtergrondtaken en een test van afrekenen met Mollie
---

## Nieuws
- [beheer] Achtergrondtaken (mail, back-ups naar Google Drive, AI) krijgen meer geheugen. Eén zware taak kan de mail niet meer stilleggen. Draai daarvoor de vaste servertaken-opdracht (taak 036).

## Changelog
- Ops: queue container `mem_limit` 256m to 512m; each of the two workers runs with `memory_limit=224M` (entrypoint.sh), so both fit with process overhead. Host task 036 puts the new compose file on apps01 (0001 + 0002 --force). Memory budget in docs/schaalgrens.md (Melding: TAK-0305).
- Tests: `CheckoutMollieFlowTest` covers the whole guest checkout end to end through the real routes and the real Mollie gateway with only api.mollie.com faked: cart, Afrekenen, order with server totals and shipping, payment start, webhook to paid, thank-you page (Melding: TAK-0302).
