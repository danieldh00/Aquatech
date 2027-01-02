# Push notifications reach the phone

Melding: TAK-0666

1. **What is there:** the push services of Apple, Google and Mozilla are allowed in the outgoing filter; the test notification goes out at once and the screen says why one could not be sent.
2. **Not yet:** Edge, because its push service has a changing host name.
3. **Choices:** a test stand (`EGRESS=test`) sends none, because a copy holds the real phones of staff (ADR 0153, addendum).
4. **For the owner:** after the release run the fixed command on the VPS for the production Hub (task 017); apps01 has task 051.
