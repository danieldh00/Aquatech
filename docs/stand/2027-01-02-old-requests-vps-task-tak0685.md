# The requests of the old website come over as VPS task 018 (Melding: TAK-0685)

- Task 018 runs `0031 --aanvragen` on hub-prod. Only adds requests that are not there yet, so it can run again.
- Skips the test stand, and a server without the old website. A failed run stays open.
- A numbered task, not a job of the gate: a new job would need an installation by the owner.
- Test: `ops/servertaken/tests/vps-servertaken.test.sh`.
