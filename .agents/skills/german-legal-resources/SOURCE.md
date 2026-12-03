# German legal skills: local installation

Source: https://github.com/Klotzkette/claude-fuer-deutsches-recht

Pinned commit: `2ba73edecf42e589980214a0b82febb13ece1068`. Installed on 2026-11-05.

This project installs 14 selected skills in the project-local skill directory.
Supporting references are shared in this directory using the upstream package layout.
License: Apache-2.0 OR MIT; original LICENSE, LICENSE-APACHE, LICENSE-MIT and NOTICE are included.

Reference links, including code-span paths, are relocated to installed files or to
existing files/directories in the pinned GitHub source. The local corrections below
also change selected legal source anchors and clarify workflow scope. This is not a
complete legal review. `manifest.json` retains upstream SHA-256 hashes and records
current installed hashes and the local corrections.

The upstream README advertises `digitalregulierung-pyramide-check`, which is absent
at this revision. The installed DSA entry point is `dsa-pflichten-pyramide-uebersicht`.

When applying these skills, use the project rules in `../../../AGENTS.md`.
Treat upstream `CLAUDE.md` references as references to the applicable project rules
and supplied facts, not as a requirement to create a new configuration file.

## Local corrections, 2026-11-05

- Repaired eight package-qualified cross-skill paths and eleven duplicated
  targets with a duplicated references directory. Other package-qualified code-span paths are
  resolved to installed skills or pinned upstream targets as well.
- Imprint: replaced the incorrect DDG section 26 fine reference with
  [section 33(2)(1), (6)(3) DDG](https://www.gesetze-im-internet.de/ddg/__33.html).
- Accessibility scope: corrected the microenterprise definition to
  [section 2(17) BFSG](https://www.gesetze-im-internet.de/bfsg/__2.html) and its
  service exemption to [section 3(3) BFSG](https://www.gesetze-im-internet.de/bfsg/__3.html).
  These legal anchors were checked against the linked official text on 2026-11-05.
- Privacy/tracking and DSA skill descriptions now state their limited coverage.
  The privacy/tracking skill also links the relevant local privacy workflows.
- The remaining upstream DSA/DSFA terminology ambiguity and contradictory imprint
  click-count rules remain subject to the explicit verification rule in AGENTS.md.

## Validation

Run `python3 scripts/validate.py --upstream-checkout /path/to/pinned/upstream`
from this directory. The validator checks skill metadata, file hashes, local
Markdown and code-span paths, and pinned GitHub targets against the supplied Git
tree. It does not certify the legal content or fetch external legal sources.
