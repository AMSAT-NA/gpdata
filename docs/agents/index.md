# Agents — gpdata

Decisions about how gpdata is built, tested and deployed, and why. Where
this folder says nothing, follow `docs/agents/` in
[AMSAT-NA/amsat-it-infra](https://github.com/AMSAT-NA/amsat-it-infra/tree/main/docs/agents)
(conventions, repository security, image updates).

* [architecture.md](architecture.md) - What runs where, configuration, the login model, the database, what is still to do
* [deploy.md](deploy.md) - Deploying to azure193 (orbdata.amsat.org): the workflow, variables and secrets, what lives on the server
* [changelog-convention.md](changelog-convention.md) - Every PR adds a `CHANGELOG` entry: format, dating, conflicts
* [monitoring.md](monitoring.md) - The job schedule, `health.php` and the Uptime Kuma checks built on them
* [migration.md](migration.md) - Moving the live service off newark192
