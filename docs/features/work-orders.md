# Werkorders
Accepted quotes become work orders with steps and staff; staff book hours and material, upload photos, see a cost-versus-quote comparison (Nacalculatie), a Urenstaat per period and today's jobs (Vandaag).
Where: frontend/src/views/werkorders/WerkordersView.vue, backend/app/Domains/WorkOrders/WorkLog.php, frontend/src/views/werkorders/UrenstaatView.vue, frontend/src/views/werkorders/VandaagBlok.vue, frontend/src/views/werkorders/WerkorderNacalculatie.vue
ADR: 0080, 0081, 0084

Stock (WorkOrderStock, Melding: TAK-0185): Gereed books the planned material that is still needed off once (source `gereed:<number>`); those bookings count as booked, so a later save of a Gereed work order books nothing again and reopen + Gereed books only the difference. Bewaking check `werkorder-dubbel-afgeboekt` (DoubleBookedStock, read-only) names work orders that Gereed booked off more than planned before this fix, with the excess per article; the beheerder books a Correctie on the article.
Material after Gereed (Melding: TAK-0331): what Gereed booked off for an article counts as already used by the work order's material lines, so registering material afterwards takes from stock only what goes beyond it (stock drops once in total); removing a line returns only that excess.
