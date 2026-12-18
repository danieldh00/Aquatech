# Factuurmail: betaallink alleen als online betalen aan staat

1. **Wat er staat:** online betalen van facturen (mail, betaallink, portaal) volgt nu ook de schakelaar "Online betalen" bij Webshop > Betalen, net als de oude app. Melding: TAK-0127.
2. **Wat nog niet:** niets.
3. **Keuzes van de bouwer:** één regel in `InvoicePayments::enabled`, zodat mail, link en portaal dezelfde uitkomst geven.
4. **Handwerk voor de eigenaar:** geen. Controleer na de release dat "Online betalen" aan staat als facturen online betaald moeten kunnen worden.
