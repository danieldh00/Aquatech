# Work order from order, Meerwerk, nacalculatie, result per project (Melding: TAK-0353, TAK-0354, TAK-0356, TAK-0357)

1. **Done:** migration 0656, ADR 0170; order to work order, Meerwerk with approval, nacalculatie as the only booking of work order
   material, result per project with Excel; pc and mobile app. "Only once" is tested for reservation, booking and invoice.
2. **Existing data:** finished work orders have no final nacalculatie yet. What Registering or Gereed booked before is counted, so
   making them final books only the difference.
3. **Check by hand:** a work order in Bewaking check `werkorder-dubbel-afgeboekt` that was already corrected by hand gets that
   correction back when made final.
