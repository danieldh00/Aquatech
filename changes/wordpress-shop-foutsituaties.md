---
titel: WordPress-shop houdt altijd de laatste werkende instellingen
---

## Changelog
- `taak 0024 --installeren` controleert nu ook de instellingen van nginx voordat er iets wordt vervangen. Wordt het commando afgebroken, dan blijven de laatste werkende bestanden bewaard. Lukt het na `--stoppen` niet met de nieuwe instellingen, dan start de shop op de oude.
