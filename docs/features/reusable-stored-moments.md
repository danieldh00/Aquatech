# Reusable: Tijden opslaan in de database
Every moment is stored as the real moment, whatever the time zone of the database server or of the Carbon value (Melding: TAK-0414).
Where: backend/app/Support/Database/ (`MomentGrammar` writes `Y-m-d H:i:sP`, `MomentConnection` uses it, bound in `AppServiceProvider`); `timezone` UTC in config/database.php; test: tests/Feature/Fundament/StoredMomentsTest.php
- Pass a Carbon object to a model or a query binding, never a text without offset such as `toDateTimeString()`: PostgreSQL reads that as UTC.
- Times read from the database are in UTC. Call `setTimezone('Europe/Amsterdam')` before showing a time or taking the day of it.
- A `date` column keeps the day as written; the offset is ignored there.
- Eloquent compares a `date` attribute with its offset: a day set as a Dutch Carbon counts as changed even when it is the same day. Set the day as text (`toDateString()`) where `isDirty()` or `wasChanged()` matters.
- The day of a stored moment: `App\Support\LocalDay::of($text)`; never cut the first ten characters of a UTC time, that is the previous day just after midnight (Melding: TAK-0395). On the screen: `momentDate` in frontend/src/api/invoices.ts.
