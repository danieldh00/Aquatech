# ADR 0188: Google Ads and Tag Manager in the shop

Status: accepted (2026-12-30), Melding: TAK-0596; the choices below are the advised options of the builder (ADR 0018).

## Context
The shop measured with Google Analytics and Clarity behind one consent, Analytisch. Advertising needs its own consent, and the same purchase can easily be
counted twice when Google Ads runs both directly and through Tag Manager.

## Decision
1. **One script, one consent record.** `analytiek.js` gets the category Marketing. `null` in the record means "never asked", so the banner only returns for a
   category that is new. Marketing is never ticked beforehand.
2. **Tag Manager belongs to Marketing**, because what it holds is decided outside the app. Without that consent the container is not requested.
3. **Tag Manager takes the place of the direct Google Ads tag.** The server leaves the Google Ads ID out when the container is on. Google Analytics stays
   direct, so it keeps working for visitors who only allow Analytisch.
4. **Google gets no user data.** Google can detect e-mail addresses, phone numbers and addresses on a page by itself, a switch in the Google account that we
   do not control. The page sets `user_data` to null before anything loads, which turns that off in the page.
5. **The Content-Security-Policy stays strict.** Only the hosts for Google Ads are added, only when advertising is on; no inline scripts and no eval. So
   custom HTML and custom JavaScript in a container do not work.

## Consequences
- Enhanced conversions are not possible until this is decided differently, together with the privacy statement.
- An existing container of another site may need a different trigger: the shop sends the event `purchase`.
