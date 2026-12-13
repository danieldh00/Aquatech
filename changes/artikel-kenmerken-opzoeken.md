---
titel: Kenmerken van een artikel opzoeken met AI
---

## Nieuws
- [voorraad] Bij Afbeelding en PDF's staat de knop Kenmerken opzoeken: de AI van je organisatie zoekt technische kenmerken op internet (bij voorkeur bosta.com) en voegt alleen toe wat een gevonden pagina letterlijk bewijst. Eigen specificaties worden nooit overschreven.

## Changelog
`POST /api/articles/{article}/specs/lookup` (throttle 20/min, right `voorraad`): `ArticleSpecResearch` zoekt via de Anthropic web search met de sleutel van de organisatie (nooit een abonnement), neemt een verzoek uit het dagmaximum (terug bij een fout van de dienst) en valideert met `SpecValidator` tegen de https-adressen die de zoekopdracht echt teruggaf (bron, bronzin, alle getallen en eenheden in de zin). Gebruiksfeature `kenmerken_zoeken` in AI-kosten. Frontend: knop in `ArticleMedia.vue`.
