# Labour of options and order payments (TAK-0443, TAK-0444)

Found by the code review of release PR 1233.

**Done**
- TAK-0443: a fixed labour post on an Installatie quote never holds the hours of an optional line; the screen does not offer the link.
- TAK-0444: a bank payment is refused when a work order took the order over meanwhile; the confirmation of a change names only what
  was paid; an unpaid deposit is asked before the order; the deposit of a quote comes off its orders on account once.

**Choices**
- A labour post that is an option itself may take the hours of an option, and then always counts them: also when the option is off at
  the save.
- The hours of a chosen option without such a post are not in the hours for the planning, as was already so for the automatic line "Arbeid".
- With an open deposit the bank details stay in the mail, after the sentence that the deposit comes first: no new mail follows later.

**Not in this PR**
- The ten other points of that review: TAK-0445, TAK-0446, TAK-0447, TAK-0448.

**Work for the owner**
- None.
