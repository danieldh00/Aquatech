# Quotes Handel and Installatie (Melding: TAK-0360, TAK-0361, TAK-0362, TAK-0364, TAK-0365, TAK-0366)

1. **Done:** migration 0657, ADR 0172; kind of quote, posts, installation time and labour, travel, crew, quote from a plan with
   "Nog in te delen"; work order with material per post, crew per day, drawing and cost per person; Soort in four lists, the KPI's and Excel.
2. **Later:** templates with choice fields (TAK-0367), see `2026-12-22-sjablonen-keuzevelden-tak0366-0367.md`.
3. **Choices of the builder:** ADR 0172. Travel uses the free plan of openrouteservice; without a key the kilometres and minutes are typed.
   The kind of an order, work order or invoice follows from its quote; the drawing is drawn live from the plan, without background photo.
4. **For the owner:** make an openrouteservice key and enter it at Beheer > Koppelingen > Reistijd en afstand; run the open server task
   (apps01 042, VPS 008) that allows the map service.
