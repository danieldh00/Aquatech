---
titel: Meer PDF's van fabrikanten in de webshop en een rustiger menu
---

## Nieuws
- [artikelen.inzien] PDF's van fabrikanten die eerder de melding "Deze PDF gebruikt een compressie die niet wordt ondersteund" gaven, kun je nu meestal gewoon op de productpagina tonen.
- [artikelen.inzien] Een subartikel toont de PDF's van het hoofdproduct. Staat dezelfde PDF ook bij het subartikel zelf, dan staat hij in de webshop maar één keer.
- Open je Beheer in het menu, dan klapt Installatie niet meer vanzelf mee open.

## Changelog
`PdfRebuild` haalt ASCII85Decode en ASCIIHexDecode van streams af (`PdfAscii`) en controleert het resultaat opnieuw op decompressiebommen; LZW en RunLength blijven geweigerd. De catalogus laat een PDF van een subartikel weg als het hoofdproduct hetzelfde bestand toont. De zijbalk houdt op pagina's zonder groep de stand die hij had. Melding: TAK-0682, TAK-0683, TAK-0681.
