# Meldingen of aquatechservice.nl in the hourly run

- Done: the hourly run reads the dashboard project PRJ-0010 next to AquaTech. Rules: `docs/WERKWIJZE.md`, *User reports*; gate input: `docs/release-develop-master.md`.
- Choice: an item stays in its own project with its own TAK code. The release gate looks at codes, not at projects, so it only gets a second answer of the dashboard and did not change.
- Limit: only the dashboard connector can read PRJ-0010; the token of the bash fallback sees AquaTech only. The run reports it when the project cannot be read.
- Follows: after the switch of the website the rules for the time before it can go.
