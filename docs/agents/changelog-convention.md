# CHANGELOG convention

Every PR adds an entry to the root [CHANGELOG](../../CHANGELOG), unless
the person directing the work says otherwise. Dependabot's PRs don't. This
follows
[satellite-pass-predictions' convention](https://github.com/AMSAT-NA/satellite-pass-predictions/blob/main/docs/agents/changelog-convention.md),
which has the reasons. In short:

- A flat list, oldest first: new entries go at the end, as bullets under
  the date.
- Short: the main change, for people who use or run the site, not a list
  of files or commits (Matt, 2026-12-22).
- End with the issue and PR numbers, e.g. `(Issue #25, PR #26)`. Open the
  PR first, then add the entry with its number.
- The date is the day the PR merges (UTC). Use `TBD:` while the PR is
  still changing, and replace it with today's date when it's ready to
  merge. If it's still open on a later day, re-date it.
- If two open PRs conflict here, merge `main` into the second and keep
  both entries.
