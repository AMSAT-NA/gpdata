# Agents — gpdata

Decisions about how gpdata is built, tested and deployed, and why. Where
this folder says nothing, follow `docs/agents/` in
the AMSAT IT Internal repo (conventions, repository security, image
updates). That repo is private and this one is public: call it that, with
no name or link (Matt, 2026-12-22).

* [architecture.md](architecture.md) - What runs where, configuration, the login model, the database, what is still to do
* [deploy.md](deploy.md) - Deploying to azure193 (orbdata.amsat.org): the workflow, variables and secrets, what lives on the server
* [monitoring.md](monitoring.md) - The job schedule, `health.php` and the Uptime Kuma checks built on them
* [migration.md](migration.md) - Moving the live service off newark192
