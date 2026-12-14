# Microsoft 365-mail en AI-sleutel onder Koppelingen (2026-12-14)

## Gedaan
- Automatische inrichting van Microsoft 365-mail 1-op-1 overgenomen uit de oude app (`mail-graph-setup.js`):
  `App\Domains\Mail\GraphSetup` + `GraphSetupController`, routes onder `/api/admin/mail/graph-setup`.
  Verschil met de oude app: de inlogsessie staat versleuteld in de cache (PHP heeft geen geheugen tussen verzoeken),
  met een lock per sessie zodat twee polls nooit dubbel inrichten.
- Scherm Beheer > Koppelingen > Microsoft 365 (mail): automatisch inrichten, handmatige velden, testmail.
- Scherm Beheer > Koppelingen > AI-sleutel: sleutel, *Sleutel testen*, modellen en limieten.
- Beheer > Instellingen toont alleen nog algemene instellingen (gedeeld formulier `components/settings/SettingsForm.vue`).
- Instellingen en geheimen zelf zijn ongewijzigd (zelfde sleutels), dus niets gaat verloren.

## Niet gedaan / volgt
- De vervaldatum van het clientgeheim wordt (zoals in de oude app `graphSecretExpires`) niet als instelling bewaard;
  alleen getoond na het inrichten. Een melding bij het verlopen kan later via de bewaking.
