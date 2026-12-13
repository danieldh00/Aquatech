# Stand 2026-12-13: oude app in de proefomgeving bijwerken

- Wat er staat:
  - De proefomgeving draait een eigen kopie van de oude app (service `oudeapp`, image `aquatech:latest`). `0002-stack-bijwerken.sh` haalde alleen de images van de nieuwe stack op; `compose up` haalt nooit zelf op. Daardoor bleef de webshop in de proef op de versie van de eerste start (1.67.7) en kwam bijvoorbeeld de weergave van de oude webshopcategorie (PR 747) niet aan.
  - Bij `DB_MODE=proef` lost 0002 nu ook `aquatech:latest` (of `OLD_APP_IMAGE_REPO` uit `.env`) op naar een digest en zet die als `OLD_APP_IMAGE` in `images.env`. Een nieuwe release van de oude app is dan een nieuwe digest en werkt de proef bij, met dezelfde terugval als de nieuwe stack.
  - Oude servertaak `026-proefomgeving-oude-app-bijwerken`: zet de repo-checkout van de proef op de vaste commit (0001, .env en geheimen blijven) en draait 0002 meteen.
- Wat nog niet: niets. Nummer 026 was in docs en 0004 genoemd voor de overstap (nog niet toegevoegd); de overstap wordt nu 027 (0004 en cutover.md bijgewerkt). Taak 026 bevat niets van de overstap.
- Keuzes van de bouwer: de proef volgt `:latest` in GHCR, niet het image dat productie toevallig lokaal heeft; zo hangt de proef niet af van het uitrolvenster van productie. Een nieuw oude-app-image komt er alleen in met een geldige cosign-handtekening van `release.yml` op master (zoals productie); zonder cosign, bij een ongeldige handtekening of een mislukte pull blijft de vorige versie en werkt de nieuwe stack gewoon bij. Taak 026 wacht op een lopende timerrun (`HUB_UPDATE_WAIT=900`) in plaats van stil over te slaan.
- Handwerk voor de eigenaar: één keer het vaste servertaken-commando draaien (taak 026). Daarna niets meer.
