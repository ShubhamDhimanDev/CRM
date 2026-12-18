# Guides

Developer how-tos and project conventions (local setup, adding a CRM module,
testing patterns). Written only when the user asks or a plan calls for it.
Template: [guide.md](../templates/guide.md).

| Guide                                                             | Topic                                                                                                                | Status  | Updated    |
| ----------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- | ------- | ---------- |
| [Queue workers and the scheduler](queue-workers-and-scheduler.md) | Named queues, `composer run dev`, supervisor/systemd workers, scheduler cron, deploy restart, failed jobs and alerts | current | 2026-12-11 |
| [Serving uploaded brand images](brand-image-storage.md)           | `BRAND_DISK`, `php artisan storage:link`, the `APP_URL` dependency, deploys and object storage                       | current | 2026-12-17 |
