# Agents — gpdata

Decisions about how gpdata is built, tested and deployed, and why. Where
this folder says nothing, follow `docs/agents/` in
the AMSAT IT Internal repo (conventions, repository security, image
updates). That repo is private and this one is public: call it that, with
no name or link (Matt, 2026-12-22).

**Every pull request has an issue.** Open (or find) the issue first and
link it from the PR body (`Closes #N`, or `Part of #N` when the PR doesn't
finish it). The issue says what's wrong or wanted and why; the PR says
how. (Matt, 2026-12-20.)

* [architecture.md](architecture.md) - What runs where, configuration, the login model, the database, what is still to do
* [deploy.md](deploy.md) - Deploying to azure193 (orbdata.amsat.org): the workflow, variables and secrets, what lives on the server
* [changelog-convention.md](changelog-convention.md) - Every PR adds a `CHANGELOG` entry: format, dating, conflicts
* [monitoring.md](monitoring.md) - The job schedule, `health.php` and the Uptime Kuma checks built on them
* [migration.md](migration.md) - Moving the live service off newark192
