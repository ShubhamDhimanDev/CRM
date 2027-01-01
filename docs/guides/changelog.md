---
id: GUIDE-changelog
title: Changelog of the CRM releases
type: guide
status: current
owner: devops-engineer
created: 2026-12-26
updated: 2027-01-01
related: [TASK-0145, ADR-0008, PLAN-0001]
tags: [release, changelog, versioning]
---

# Changelog of the CRM releases

One section per release, newest first (ADR-0008 section 7), with the headings
Added, Changed, Deprecated, Removed, Fixed and Security where they apply.

## When to use this

- Before a release: finish its section and set the date.
- Before upgrading a client: read every section after their version, and the
  upgrade guide when the major version changes.

## 1.0.0 (not released)

Draft of the first release. Checks on MySQL, security and QA reviews are still
to come.

### Added

- **Installing:** `crm:install` with a guided setup and an industry pack,
  `crm:upgrade` for later versions, modules that can be switched off.
- **Users and rights:** invitations, roles and permissions, teams and branches,
  own, team or all records, two-factor login (required for
  Owner and Admin) and passkeys, an audit log.
- **Settings of the brand:** name, logo and colours, region, currency, tax,
  business hours, custom fields, tags.
- **Leads:** website forms with an embed script, Meta
  lead forms, entry by hand and CSV import; channels, rules that assign leads,
  alerts, an automatic answer, a warning when nobody reacts, duplicates and
  merging.
- **Lead scoring:** points and bands such as Hot, set in the admin panel, and an alert to
  the managers.
- **Incomplete leads:** a website form that a visitor left can become a lead, when they
  agreed. Off until switched on for a form.
- **Product finder:** visitors of the website look for products of the catalogue above a
  form, and the deal shows which ones they asked about. Off until switched on for a form;
  sell prices are shown only when chosen.
- **Sales:** contacts, pipelines as board and list, saved views, search, notes,
  calls, tasks, a daily agenda, CSV export. The pack for mobile service businesses
  brings a view of today's paid-social leads that nobody contacted.
- **Email:** each user connects their own Google Workspace mailbox, writes to
  customers from a contact or deal and sees the answers there; a conversation can
  be private.
- **Delivered and returned emails:** quotes, invoices, campaigns and the timeline show whether
  an email arrived. The CRM stops writing to an address that does not exist and tells whoever
  sent the email. Works once Postmark is connected.
- **WhatsApp:** customers write to the WhatsApp number of the business, staff read and answer
  on the page Chats, and somebody new becomes a lead. Works once a WhatsApp Business account
  is connected; Meta charges for some messages.
- **Google Ads lead forms:** leads that people leave in an ad on Google come in like those of
  Meta. Works once the key is entered in each lead form at Google.
- **Messenger:** messages to the Facebook page come to the page Chats and can be answered there.
  The Chat button of the Google business listing can open Messenger, WhatsApp or SMS. Works once
  a Facebook page is connected.
- **Conversion events:** the CRM can tell Meta which leads of its ads became qualified or
  bought. This sends customer data to Meta. Off until switched on under Admin, Leads,
  Conversion events, where it says what is sent.
- **AI help:** Claude sums up a deal, and drafts the answer to a chat or an email when somebody
  asks. A person checks and sends it. Works once an account of Anthropic is connected, which
  charges for each text and gets the messages of that customer.
- **Quotes:** catalogue with price changes and import, quotes with versions, PDF,
  a page where the customer accepts, follow-up tasks.
- **Invoices and payments:** invoices by hand or automatic, voiding,
  payments by hand and with Stripe, receipts, reminders, refunds
  made in Stripe.
- **Jobs:** technicians, business hours, booking windows, a calendar, "My jobs",
  confirmations and reminders to customers. On a phone, technicians navigate to a
  job, tick a checklist, add photos and let the customer sign. A dispatch board gives
  jobs to technicians and vehicles and opens the route of a day in Google Maps.
  "On my way" emails the customer when the technician will arrive.
- **Privacy:** erasing the personal data of a contact for good, by hand or 30 days
  after deleting or merging it.
- **Automation:** rules with switches and waiting times, templates for customer
  messages, a log of what ran and what is planned.
- **Claude:** users connect their own Claude, which can then read and change the
  records and admin settings they may change themselves.
- **Dashboard:** new leads, response time, open pipeline, won revenue and
  conversion.
- **Reports:** sales by owner, and leads, wins and won value by source, channel and
  campaign, as CSV and PDF, and by email every week or month once switched on.

### Accounting

- **Accounting sync with Xero:** issued invoices, credit notes, payments and refunds go to
  Xero every few minutes, with the customer. What Xero refuses shows on the invoice, with the
  reason. Off until Xero is connected and the sync is switched on under Admin, Commerce,
  Accounting sync. Payments entered in Xero do not come back.
- **Map of the jobs:** the Dispatch page shows a day on a Google map, by technician and in
  order. Off until Google Maps is connected under Admin, Integrations, Connections, with the
  client's own Google account. Google charges above a free number of maps and addresses.

### Card readers

- **Card payments in person:** staff send the amount of an invoice to a card reader of Stripe, and
  the CRM records the payment and sends the receipt. Off until Stripe is connected and a reader is
  chosen under Admin, Commerce, Card readers. Only readers with their own internet connection work.
- A Stripe connection made before needs write access to PaymentIntents and Terminal for its
  restricted key, and the event `payment_intent.succeeded` for its webhook.

### Company accounts

- **Companies:** customers that are businesses, with their contacts, their vehicles (or
  what the settings call them) and their deals. A deal says which vehicles it is about.
- **Terms:** a company can have its own payment terms, a credit limit and a hold with a
  reason. The limit and the hold warn on the company and its deals and block nothing.
- **Invoices:** for a contact of a company they carry the name, business number and
  vehicles of the company and its due date. Issued invoices do not change.

### Credit notes and refunds

- **Ad spend:** entered by hand or imported from the file of an ad platform; the source
  report then shows the cost per lead and the return on ad spend.
- **Credit notes:** take something off an issued invoice, per line and with the tax,
  with a number, a PDF and an email to the customer. Their title can be changed, for
  example to "Adjustment note" in Australia.
- **Refunds:** give money back by hand or through Stripe, up to what the credit notes
  leave to refund. A restricted Stripe key needs write access to Refunds.

### Stock and promotions

- **Stock:** count how many of a product are on hand. Quotes show it to staff and warn
  when there is not enough; an issued invoice takes its products off and a voided one
  puts them back. Products that nobody counts work as before.
- **Promotions:** buy a number and pay for fewer, an amount off each, or a percentage off
  a first order, between two dates. Quotes get the best one by themselves when they are
  saved; a discount by hand wins. Under Catalogue, Promotions.
- New rights: `catalogue.stock.update` (Admin, Manager) and `catalogue.promotion.update` (Admin).

### Admin menu

- The admin menu is shorter: one group is open at a time, and a search field finds a
  page by its name. The pages for leads and for bookings moved out of Sales into groups
  of their own. No address changed.

### Follow-up emails

- **Review requests:** an email the day after a job, once the review link is entered
  under Admin, Reviews and tracking.
- **Email sequences:** emails a customer gets while their deal stays in a stage, written
  under Admin, Email sequences.
- **Win-back emails:** one email 30 days after a deal was lost. On after the upgrade, for
  deals lost from then on; switch it off under Admin, Automation rules.
- **Customer portal:** at `/portal` customers sign in with a link sent to their email
  address and see their quotes, invoices and bookings. Switch it off under Admin, Modules.
- **Service reminders:** after a job the next service of the vehicle is planned, 6 months
  later. The customer gets an email two weeks before, and a colleague a task to call a week
  after, unless a job is booked. On after the upgrade, for jobs marked done from then on;
  change it under Admin, Service reminders. The list is in the menu.
- **Campaigns:** one email to many customers, chosen with filters, now or at a set
  time, under Admin, Campaigns. Only customers who agreed to marketing emails get it:
  noted on the contact page, by a tick box in a website form or by a contact import.
  Existing customers have no consent on record until it is noted.
- **SMS and phone calls:** connect a Twilio account under Admin, Connections. Until then nothing
  changes. After that:
    - "Call the customer" on contacts and deals rings your own phone first and logs the call. Add
      your number under Settings, Profile.
    - Calls to the business number ring the phones set under Admin, Phone calls. Missed calls and
      SMS from unknown numbers become leads.
    - Customers get the booking messages, "on the way" included, by SMS as well as by email.
      Change or switch off the texts under Admin, Message templates. Every SMS costs money.
    - Managers get an SMS about a hot lead once their profile has a number.
    - SMS campaigns go to customers who agreed to SMS, which is a consent of its own. A reply of
      STOP ends it.
- **Unsubscribe:** every one of these emails has a link to stop them, and staff can switch
  them off on the contact page.
- **Opened emails:** the timeline notes when a customer first opens an email. A hint only,
  and it can be switched off.

### Backups

- Every day the database, the uploaded files and the settings of the server are backed
  up, encrypted when a password is set. Admins see the backups under Admin, Backups,
  and are told when one fails. Encrypted copies go to Amazon S3 once an account is
  connected. See [Backups](backups.md).

### Security

- A changed or reset password signs out every other browser, and a new email
  address needs the current password.
- Web forms and ad leads no longer change a contact that exists already; what is new
  stands with the enquiry.
- Security headers on every page, and the same answer to "forgot password" for
  known and unknown addresses.
- Inertia's developer tools stay off unless `INERTIA_DEVTOOLS_ENABLED` is set.
- Pages run only the CRM's own scripts, and browsers stay on HTTPS for 30 days after a
  visit.
- A changed email address opens the customer portal only after somebody who may see all
  documents of the customer approved it.
- Limits on "forgot password", and on sign-ins from one address across accounts.
- Reviews REV-0021 to REV-0025 and REV-0030 cover sign-in, leads, payments, email,
  bookings, the customer portal, the Claude connection and the deploy.

### Not in this release

- Notes about delivered and bounced emails: they need an email provider that reports them.

## Upgrade notes

### To 1.0.0

This is the first release, so no client has to upgrade to it. On a development
or staging install made before it:

1. Run `php artisan crm:upgrade`. It runs the migrations, adds new permissions
   and adds the new templates, rules and views of the pack.
2. Restart the queue workers.
3. Roles that were already there keep their rights. The default role for field
   technicians does not see deals any more; take the right away by hand where
   that is wanted.
4. Owners and Admins without two-factor login set it up at their next click. Tell
   them before the upgrade: they need an authenticator app on their phone. For
   somebody who lost phone and recovery codes, run
   `php artisan crm:two-factor:reset their@email.address` on the server.
5. The scheduler erases contacts that were deleted or merged more than 30 days ago,
   for the first time in the night after the upgrade. This cannot be undone. Look at
   them before the upgrade if any may still be needed.
6. A database user that may not update `audit_logs` needs `UPDATE` on
   `subject_label`, `diff`, `context`, `ip_address` and `user_agent`.
7. Owners and Admins may connect Claude after the upgrade. Where that is not wanted,
   switch off the module "Claude" or take the permission from the role Admin.
8. Set `APP_URL` in `.env` to the real address: the link in the password email uses
   it. Servers that are not `local` ask for strong passwords from now on, also with
   `APP_ENV=staging`; passwords already set keep working.

## Gotchas

- `config/crm.php` holds the version. It changes in the commit of the release,
  not before.
