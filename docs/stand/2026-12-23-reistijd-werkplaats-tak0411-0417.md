# Travel and workshop time per job (TAK-0411, TAK-0417)

1. **What is there:** travel, time on site and the total for the planning on the Installatie quote and the work order; one
   typed "Tijd in werkplaats" per job; Prefab per article line; the list "Voorbereiden in werkplaats" on the work order and
   on the Werkbon in the mobile app. The planning uses the time on site plus the travel. No migration: jsonb.
2. **What not:** material that a sales order delivers is not on the work order, so its Prefab lines are not listed there.
   The planning draws hours, it does not reserve time in the workshop. Automatic kilometres need the openrouteservice key.
3. **Builder's choices:** the installers in the total are "Monteurs in de prijs", not the crew. Travel is not divided: they
   travel together. A work order without a crew takes the days of the quote (before: the days of one installer alone), and
   its planned travel in the nacalculatie counts every installer. Only the administrator changes the time and the ticks.
4. **Work for the owner:** none.
