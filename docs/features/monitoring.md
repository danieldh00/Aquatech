# Bewaking en meldingen
The app checks itself (database, disk, backups, mail, integrations) and notifies admins by mail or webhook, with incident history.
Where: frontend/src/views/BewakingView.vue, backend/app/Domains/Monitoring/
ADR: 0116

Check `koppelingen-opgeruimd` (Melding: TAK-0199): counts the links that migration 0646 cleaned before adding foreign keys (a link to a work order, web order, quote or plan that no longer existed). Every cleaned row is kept in the table `fk_orphans` (whole row of a deleted reservation, old value of an emptied link) so it can be traced and put back by hand. Warning for 14 days after the cleaning, then an information line; none = ok.
