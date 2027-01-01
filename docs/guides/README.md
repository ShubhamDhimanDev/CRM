# Guides

Developer how-tos and project conventions (local setup, adding a CRM module,
testing patterns). Written only when the user asks or a plan calls for it.
Template: [guide.md](../templates/guide.md).

| Guide                                                                     | Topic                                                                                                                | Status  | Updated    |
| ------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- | ------- | ---------- |
| [Queue workers and the scheduler](queue-workers-and-scheduler.md)         | Named queues, `composer run dev`, supervisor/systemd workers, scheduler cron, deploy restart, failed jobs and alerts | current | 2026-12-11 |
| [Serving uploaded brand images](brand-image-storage.md)                   | `BRAND_DISK`, `php artisan storage:link`, the `APP_URL` dependency, deploys and object storage                       | current | 2026-12-17 |
| [Privacy and personal data](privacy-and-personal-data.md)                 | Outside services, how long data is kept, showing, correcting and deleting the data of a person                       | current | 2026-12-26 |
| [Release flow](release-flow.md)                                           | From `dev` over staging and the tag to each client install, resetting staging, going back; not tried on a server yet | current | 2026-12-26 |
| [Automatic deploy to the test server](automatic-deploy-to-test-server.md) | GitHub Actions deploy of `main` to staging on HestiaCP: server setup, secrets, first install, failed deploys         | current | 2026-12-28 |
| [Changelog](changelog.md)                                                 | What each release brings, and upgrade notes; 1.0.0 is a draft                                                        | current | 2026-12-28 |
| [Add an action for Claude](add-an-action-for-claude.md)                   | Listing a new route for the MCP server, choosing its kind, testing it                                                | current | 2026-12-28 |
| [Connect Claude to the admin panel](connect-claude-to-the-admin-panel.md) | Server steps, connecting in Claude, ending a connection                                                              | current | 2026-12-28 |
| [Backups](backups.md)                                                     | Daily backups, their password, copies off the server, going back to one, moving to a new server                      | current | 2027-01-01 |
