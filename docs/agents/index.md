# Agents — gpdata

Decisions about how gpdata is built, tested and deployed, and why. Where
this folder says nothing, follow `docs/agents/` in
[AMSAT-NA/amsat-it-infra](https://github.com/AMSAT-NA/amsat-it-infra/tree/main/docs/agents)
(conventions, repository security, image updates).

**Every pull request has an issue.** Open (or find) the issue first and
link it from the PR body (`Fixes #N` / `Closes #N`, or `Part of #N` when
the PR doesn't finish it). The issue says what's wrong or wanted and why;
the PR says how. (Matt, 2026-12-20.)

* [architecture.md](architecture.md) - What runs where, configuration, the login model, the database, what is still to do
* [deploy.md](deploy.md) - Deploying to azure193 (orbdata.amsat.org): the workflow, variables and secrets, what lives on the server
* [monitoring.md](monitoring.md) - The job schedule, `health.php` and the Uptime Kuma checks built on them
* [migration.md](migration.md) - Moving the live service off newark192
