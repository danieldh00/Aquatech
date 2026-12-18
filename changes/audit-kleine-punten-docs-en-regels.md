---
titel: Aanbetalingsfactuur klopt op de cent, kleine auditpunten en documentatie
---

## Nieuws
- Een aanbetalingsfactuur toont nu precies het afgesproken bedrag; de eindfactuur trekt dat bedrag er tot op de cent weer vanaf.
- Werkorders en offertes rekenen het jaar en de verloopdatum in Nederlandse tijd.
- Materiaal dat al via een verkooporder is gefactureerd, verschijnt niet meer als "Meerwerk" op de eindfactuur van de werkorder.
- Een artikel dat uit een back-up wordt teruggezet, krijgt ook zijn oude nummers, leveranciers en verpakkingen terug; een teruggezette werkorder herberekent zijn voorraadreservering.
- Het uitzetten of inkorten van de Google Drive-kopie, het verbreken van de verbinding en het korter bewaren van back-ups vragen nu je wachtwoord.

## Changelog
- Melding: TAK-0192, TAK-0191, TAK-0193.
- F-03: deposit invoice lines are gross (`prices_incl`), the final invoice deducts the exact net that gives the same gross (`QuoteDeposits::exactNet`).
- F-04: `WorkOrderInvoicer` ignores quote codes that sales orders already invoiced when it looks for "Meerwerk".
- F-07: `Quote::isExpired` and `WorkOrderBook` use Europe/Amsterdam.
- F-08: `RecordRestore` restores article aliases, suppliers and packagings and re-syncs work order reservations.
- F-01/F-02/F-06/F-09: migration 0644 adds the safe missing foreign keys (quotes, plans; orphans cleaned first, DEFERRABLE) and lookup indexes.
- S-03: `UpdateDriveRequest`, `DisconnectDriveRequest` and `ScheduleRequest` ask the own password when weakening (`ChecksPassword::checkPassword`); S-08: `verify_dump` refuses a server dump without `.hmac`.
- T-09: php-fpm `pm.max_children` 6 (container 512 MB).
- TAK-0193: convention guards (`ConventionsTest`, `conventions.spec.ts`) with baselines that only get shorter.
- TAK-0191: `docs/hub-verwijderen-blokkades.md`, new-stack sections in the PostgreSQL version switch and scale limit docs, root `CLAUDE.md` and `AGENTS.md` point to the live stack.
