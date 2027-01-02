# ADR 0153: Push notifications in the mobile app

**Status:** accepted · **Date:** 2026-12-17 · **Changed:** 2026-12-24 (TAK-0470): one switch for push; the switches per kind and per app part are gone, a kind follows the module it is about · **Extends:** ADR 0151 (mobile app at /pwa), ADR 0143 (module switches) · Melding: TAK-0146

## Context
The mobile app (/pwa) should tell a user when something needs them: a work order planned for them or moved, a new
service request, a purchase order that needs attention. Web Push needs two pieces of cryptography: the payload is
encrypted per phone (RFC 8291, `aes128gcm`) and the server signs each request with a VAPID key (RFC 8292, an ES256
JWT). PHP libraries exist (web-push-php), but pull in several packages (JWT, ECC, Guzzle middleware) for what is
about 150 lines on top of PHP's own openssl.

## Decision
- **Own implementation on PHP openssl, no new dependency** (`backend/app/Domains/Push/WebPushCrypto.php`): ECDH P-256
  via `openssl_pkey_derive`, HKDF via `hash_hkdf`, AES-128-GCM via `openssl_encrypt`, ES256 via `openssl_sign` with the
  DER signature turned into raw r||s. A unit test reproduces the test vector of RFC 8291 appendix A byte for byte and
  verifies the JWT with openssl, so a mistake cannot pass silently.
- **VAPID key pair per organization in an internal setting** (`pushVapid`): the public key in base64url, the private
  scalar encrypted with Laravel's encrypter (`APP_KEY`). It is made on first use under a cache lock; an unreadable key
  is replaced (phones then subscribe again on their next start). The private key never leaves the server.
- **Subscriptions** in `push_subscriptions` (migration 0638): endpoint, `p256dh` and `auth` encrypted, a SHA-256 hash of
  the endpoint for the unique index per organization; a phone that signs in as another user moves to that user; at most
  10 phones per user. A phone moves only with its own keys: knowing the endpoint alone cannot take over a colleague's phone. The endpoint must be https on port 443 at a known push service (Google FCM, Mozilla, Apple,
  Microsoft): the server never posts to an address a user typed (no SSRF).
- **Opt-in per user and per kind**: the phone asks permission only after a tap (start card or Meldingen screen); per kind
  (Werkorders, Aandacht nodig, Meldingen) a user can switch it off; quiet hours 21:00-07:00 Europe/Amsterdam (on by
  default) delay a message to 07:00. Each kind is a module part under Mobiele app (`pwa-push`, `pwa-push-werkorders`,
  `pwa-push-aandacht`, `pwa-push-meldingen`) and also follows the part and module it is about, plus its right.
- **Sending is a queued, encrypted job** (`SendWebPush`, `ShouldBeEncrypted`): the job checks again that the user may
  still get the kind, 404/410 removes the subscription, 429/5xx retries (3 tries), redirects are not followed. The text
  holds no prices or customer data beyond a work order number and title.
- **Triggers**: domain events `WorkOrderScheduled` (after commit, not to the user who planned it) and
  `ServiceRequestCreated`; Aandacht nodig is compared every 5 minutes with the last seen list (first run only remembers,
  max 5 messages per round).

## Consequences
- No dependency to keep up to date; the crypto code is small and pinned by the RFC vector test.
- iPhone shows push only for the app on the home screen (iOS 16.4+); the screen says so.
- Rotating `APP_KEY` makes the VAPID key unreadable; it is then renewed and phones re-subscribe by themselves.
- **Addendum 2027-01-02 (TAK-0666):** the push services were missing in the list of allowed hosts (ADR 0059), so nothing arrived. `web.push.apple.com`, `fcm.googleapis.com` and `updates.push.services.mozilla.com` are in it now; Edge on a pc uses a changing host name and cannot be listed, so registering it is refused with that reason. The test notification is sent during the request, also in quiet hours, and the screen says why one did not go out (`PushOutcome`). A test stand (`EGRESS=test`) sends none.
