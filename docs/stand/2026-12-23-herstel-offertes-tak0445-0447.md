# Restore of one record and quotes (TAK-0445, TAK-0447)

Found by the code review of release PR 1233.

**Done**
- TAK-0445: an article comes back with the cost price of the backup, also when it became a composed product; a restore that would
  nest compositions is refused with the reason; a quote comes back with its payment moments.
- TAK-0447: erasing a customer clears the free text of quote posts and the access export shows it; copying a quote with a removed
  payment moment works; article prices of the mobile quote are not stored as typed by hand; `DocumentKind::find` filters on the tenant.

**Choices**
- A composed article gets the cost price its parts have now, not the one of the backup: the database keeps it equal to its parts.
- The copy keeps the stored name of the removed moment.

**Not in this PR**
- A work order that was removed for good comes back without its hours, material, photos, extra work and costing. This was so already
  and is now a named exception in the test that compares the archive with the restore.
- Quotes made in the mobile app before this change keep their prices as typed by hand.

**Work for the owner**
- None.
