---
titel: Alleen ondertekende versies van de nieuwe app
---

## Changelog
- Servertaak 0002 start de nieuwe app alleen met images die door `nieuw-images.yml` op master met cosign zijn ondertekend (zelfde regel als de oude app, B-03): cosign zet de kanaal-tag om naar een gecontroleerde digest, alleen die digest wordt gepulld. Zonder geldige handtekening of zonder cosign verandert er niets. Noodschakelaar `IMAGE_SIGNATURE=off` in de `.env` van de stack.
