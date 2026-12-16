# Edge Cases Flexing 💪

## UTM consent after daily aggregation

**Status: planned, not yet implemented or accepted.**

A visitor opens a public madLink page with UTM parameters and leaves the tab open. Their visit is initially counted without UTM attribution. While the tab remains open, the daily aggregation job transfers the raw visit into a daily counter and deletes the raw record. Only then does the visitor consent to internal UTM analytics.

madLink is designed to attribute that exact, already counted visit even in this case. The total count and the original combination of page, day, referrer host, and country remain unchanged.

### One visit, one deferred attribution

An attribution receipt created alongside the raw visit initially references that visit. During aggregation, the reference moves to the daily aggregate that was actually incremented, within the same transaction. A secret-keyed HMAC binds the receipt to the original five UTM values; no plaintext UTM values are stored in analytics for this purpose before consent.

- Consent before aggregation adds only the UTM fields to the raw visit.
- Consent after aggregation moves exactly one visit: source group without UTMs −1, matching destination group with the original UTMs +1.
- After successful attribution, the receipt is deleted within the same transaction. Repeated requests cannot move another visit.
- Deleted or expired receipts neither create replacement events nor restore deleted statistics.

The signed authorization stays in the delivered document and the POST body. It never enters destination URLs or persistent preference storage. Arbitrary aggregate IDs, counters, timestamps, hosts, or countries supplied by the caller are rejected. Even a copied valid token permits only the same one-time operation.

### Protection against concurrent and later changes

Aggregation, attribution, and pruning use the same transactional write protection per page. If any step of the transfer fails, the entire transaction rolls back. Later daily jobs process only remaining raw events; a full rebuild must not overwrite counters that have already been attributed.

Acceptance checks cover concurrent redemptions, simultaneous aggregation or deletion, tampered requests, rollbacks, and repeated daily jobs. Complete before-and-after comparisons must demonstrate that unrelated pages, days, and campaigns remain unchanged. Concurrency tests are planned with separate connections on SQLite and PostgreSQL.

This design has a deliberate storage consequence: outstanding receipts remain tied to individual events until redemption or deletion under the existing analytics deletion rules. The privacy notice must reflect this too.

Reference: [Implementation plan and acceptance criteria](../plans/legal-overhaul2.md).
