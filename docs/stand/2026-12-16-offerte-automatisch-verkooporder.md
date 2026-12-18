# Automatische verkooporder bij online akkoord (TAK-0040, deel 3)

## Wat er staat
- Module `verkooporder-automatisch` (hoort bij Offertes, werkt alleen met module Webshop): een online akkoord van de klant maakt zelf een verkooporder (VO-nummer) van de materiaalregels tegen offerteprijzen, met voorraadreservering. Staff-akkoord blijft handmatig ("Omzetten naar bestelling").
- Arbeid blijft op de werkorder; bij een automatische order bevat de werkorder geen materiaal meer (geen dubbele reservering) en een offerte zonder arbeid krijgt geen werkorder.
- Eén gecombineerde klantmail ("Bedankt voor uw akkoord op offerte OF-… - orderbevestiging VO-…") en één melding aan het bedrijf; de losse akkoordmail vervalt in dit geval.
- De bestelling toont "Uit offerte OF-…" als link naar de offerte (de offerte toonde de bestelling al).

## Wat nog niet
- PDF van de orderbevestiging als bijlage, en de aanbetalingsfactuur verrekend tegen de ordertotaal.
- Offerte met korting: valt terug op het oude pad (akkoordmail, handmatig omzetten), want de korting geldt ook voor arbeid.
- Gedeeltelijk handmatig omzetten, keten naar werkorder/factuur/zending, offertenummer op de factuur.

## Keuzes van de bouwer
- Alleen een online (klant)akkoord start dit; staff-akkoord niet.
- Faalt de order (al omgezet, niets te leveren), dan gaat de gewone akkoordmail alsnog uit.

## Handwerk voor de eigenaar
Geen.
