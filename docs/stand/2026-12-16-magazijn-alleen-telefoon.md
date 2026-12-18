# Magazijn alleen in de mobiele app (Melding: TAK-0132)

1. **Wat er staat:** menu-item met `device: 'phone'` staat alleen in het ☰-menu van /pwa, niet in de zijbalk op de pc, niet in de startpaginakeuze (Mijn profiel) en niet in het plannermenu. Nu: Magazijn > Orderpick. Het adres /app/orderpick… werkt op elk apparaat; knoppen in andere schermen (Te picken, bestelling) blijven.
2. **Wat nog niet:** Picken en Tellen als eigen PWA-schermen (de app opent ze nu via /app/orderpick, dat al op de telefoon werkt).
3. **Keuzes van de bouwer:** per menu-item een vlag in plaats van een aparte lijst, zodat een volgend telefoonscherm één regel is. Uitzondering op TAK-0036 "☰-menu = pc-menu": de mobiele app toont de pc-items plus de telefoonschermen.
4. **Handwerk voor de eigenaar:** geen.
