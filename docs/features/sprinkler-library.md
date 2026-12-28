# Planner: sproeierbibliotheek
Admins maintain the sprinkler housings and nozzles the planner uses, with Excel export and reset to defaults.
Where: frontend/src/views/planner/SproeiersView.vue, backend/app/Domains/Planner/SprinklerLibrary.php
ADR: 0075
The planner looks sprinklers up by article code without regard to capitals, as the assortment does (Melding: TAK-0526).
