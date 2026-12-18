# Werkorders
Accepted quotes become work orders with steps and staff; staff book hours and material, upload photos, see a cost-versus-quote comparison (Nacalculatie), a Urenstaat per period and today's jobs (Vandaag).
Where: frontend/src/views/werkorders/WerkordersView.vue, backend/app/Domains/WorkOrders/WorkLog.php, frontend/src/views/werkorders/UrenstaatView.vue, frontend/src/views/werkorders/VandaagBlok.vue, frontend/src/views/werkorders/WerkorderNacalculatie.vue
ADR: 0080, 0081, 0084

Stock (WorkOrderStock, Melding: TAK-0185): Gereed books the planned material that is still needed off once (source `gereed:<number>`); those bookings count as booked, so a later save of a Gereed work order books nothing again and reopen + Gereed books only the difference. `php artisan werkorders:dubbel-afgeboekt` lists (read-only) work orders that Gereed booked off more than once before this fix, with planned, booked off and excess per article.
