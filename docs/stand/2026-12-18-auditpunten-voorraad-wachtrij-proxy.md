# Audit points: work order stock, queue, proxy headers, CORS (TAK-0185, TAK-0189, TAK-0190)

1. **What is there:** Gereed books planned material off once (F-05) + Bewaking check `werkorder-dubbel-afgeboekt` (read-only);
   queue connection for long work with its own worker, timeouts on every queued class, unique Drive jobs, scheduler no
   longer runs long work itself; stock count number under a lock; Composer advisories fixed; only X-Forwarded-For/-Proto
   trusted; CORS only for the AI connection.
2. **What not yet:** `composer audit` in CI is a separate workflow PR (Daniël merges). Historic double bookings are only
   listed, not corrected. Mail does not have a worker of its own: it shares the normal worker with short jobs only.
3. **Builder choices (ADR 0157):** two workers in one container instead of a new compose service (no server task);
   no `failed()` that only logs again (failures are central: failed_jobs, Logboek, Bewaking); patch updates instead of
   Symfony 8.
4. **Manual work for the owner:** after deploy, check Beheer > Systeem > Bewaking (check "Dubbel afgeboekt materiaal van werkorders") and
   decide on corrections. `TRUSTED_PROXIES` in compose takes effect with the next ops checkout (0001 with a new SHA).
