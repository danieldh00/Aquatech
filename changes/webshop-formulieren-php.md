---
titel: Planner-aanmelding, Alles in winkelwagen en retouren in de nieuwe webshop
---

## Nieuws
- Aanmelden voor de planner, "Alles in winkelwagen" vanuit de planner en een retour aanvragen of intrekken werken nu volledig in de nieuwe webshop. Voor klanten verandert er niets.
- [beheer] De onzichtbare captcha van deze webshopformulieren volgt nu Beheer > Toegang & beveiliging.

## Changelog
- Melding: TAK-0181. Laravel handles POST /planner/ (PlannerSignupController), POST /winkelwagen/planner/ (PlannerCartController, new nginx location) and POST /bestelling/<id>/retour[/<rid>/intrekken]/ (ReturnFormController) itself instead of forwarding them to the old storefront; same texts, statuses, redirects, cookies and limits.
- Shared registration service Accounts/ShopRegistration (shop API and planner form); ShopCaptcha follows the new-stack captcha setting (reCAPTCHA) on the page (site key + CSP) and in the check.
- Fix: error pages drawn with the layout of a storefront page (Mijn profiel, e-mail change, form answers) read that layout with GET; before, a form's body was posted to the storefront address, which has no handler there.
- Vue: "Bevestig je e-mailadres" answer (kind check-mail) in AccountFormAnswer, equal to checkMailPage.
