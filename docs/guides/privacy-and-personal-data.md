---
id: GUIDE-privacy-and-personal-data
title: How to prepare a client's privacy disclosure and answer data requests
type: guide
status: current
owner: security-analyst
created: 2026-12-26
updated: 2027-01-01
related:
    [
        TASK-0144,
        REQ-0001,
        PLAN-0001,
        DES-0003,
        DES-0004,
        DES-0007,
        DES-0012,
        DES-0013,
        TASK-0152,
        DES-0021,
        DES-0036,
        DES-0045,
        DES-0042,
        DES-0041,
        ADR-0007,
    ]
tags: [privacy, compliance, personal-data, client-setup]
---

# How to prepare a client's privacy disclosure and answer data requests

This guide says what the CRM does with personal data, as built on 2026-12-26.
It is not legal advice: the client, with their own adviser, decides what their
privacy notice says and how long data may be kept.

## When to use this

- Setting up a client's install: to fill in their privacy notice.
- A customer of the client asks what is stored about them, or asks to correct
  or delete it.
- Connecting a new outside service, or adding one to the CRM: update the list
  below in the same change.

## Who else gets personal data

Only the services a client switches on get anything. List those in the privacy
notice, with the country where each one keeps the data.

| Service                                                       | When                                                                           | What it gets                                                                                                                                                                                                                                                                                   |
| ------------------------------------------------------------- | ------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Hosting provider of the server                                | Always                                                                         | Everything: the database, uploaded files and logs                                                                                                                                                                                                                                              |
| Email provider (SMTP)                                         | Always                                                                         | Address of the receiver and the whole email with its attachments (quotes, invoices, receipts, reminders, alerts to staff)                                                                                                                                                                      |
| Postmark                                                      | Connected as the email service                                                 | Emails to customers go there instead: the address, the whole email with its attachments, and whether it arrived. Postmark keeps its own log and a list of addresses that came back or complained                                                                                               |
| Stripe                                                        | Online payments or card readers connected                                      | Amount, invoice number, the customer's email address, and the card details the customer types on Stripe's page or presents to a card reader; the CRM never sees the card                                                                                                                       |
| Meta (Facebook, Instagram)                                    | Meta lead forms connected                                                      | Nothing about customers: the CRM collects the leads that people gave to Meta                                                                                                                                                                                                                   |
| Xero                                                          | Xero connected and the accounting sync on                                      | Name, email address, phone, address and business number of customers with an invoice, and their invoices, credit notes, payments and refunds. Erasing a contact in the CRM does not erase them in Xero                                                                                         |
| Meta (WhatsApp)                                               | A WhatsApp number connected                                                    | The messages staff write to customers, with the phone number or WhatsApp id of the customer. Meta also handles what customers write                                                                                                                                                            |
| Meta (Messenger)                                              | A Facebook page connected for Messenger                                        | The messages staff write to customers, with the Messenger id of the customer. Meta also handles what customers write                                                                                                                                                                           |
| Google Ads                                                    | Google Ads lead forms connected                                                | Nothing about customers: the CRM receives the leads that people gave to Google                                                                                                                                                                                                                 |
| Meta (conversion events)                                      | Switched on under Admin, Leads, Conversion events; off by default              | Only about customers who came from an ad of Meta: that they became a lead, were qualified or bought, and when; email address and phone number as a hash, which Meta can match with its users; the number of the lead or ad click; value and currency of a won deal. For WhatsApp ads no hashes |
| Google reCAPTCHA or Cloudflare Turnstile                      | Chosen for a website form                                                      | The visitor's IP address, and what the script of the service reads in the visitor's browser                                                                                                                                                                                                    |
| Google (Gmail)                                                | A user connects their mailbox                                                  | The emails staff write in the CRM. The CRM reads the sender and recipients of each new email in that mailbox, and keeps only emails with a known contact                                                                                                                                       |
| Push services of browsers (Google, Mozilla, Apple, Microsoft) | A user switches on push alerts                                                 | An encrypted alert for that user's browser; it can name a customer or deal, but the push service cannot read it                                                                                                                                                                                |
| Twilio                                                        | Connected for SMS and calls                                                    | Phone numbers of customers and of staff who gave theirs, the text of every SMS, and when and how long a call was. Twilio keeps its own log                                                                                                                                                     |
| Anthropic (Claude)                                            | Connected for AI summaries and drafts, and only when a user presses the button | For a summary: name of the customer, details of the deal, and its notes, calls, emails that are not private, and chats. For a draft: that conversation and what the user typed. Anthropic keeps requests for up to 30 days; erasing a contact does not reach them                              |
| Google (Maps)                                                 | Google Maps connected                                                          | The addresses of jobs, without names, when somebody opens the map of a day; and the IP address and browser of the staff who look at the map                                                                                                                                                    |
| Object storage                                                | Files kept outside the server                                                  | Uploaded files and PDFs                                                                                                                                                                                                                                                                        |

- The font of the CRM is part of the release and comes from the client's own
  server, so no font service sees visitors.
- There is no analytics or advertising script in the CRM.
- Calls through Twilio are not recorded.
- Conversion events share personal data for advertising. Before switching them on, name them in
  the privacy notice and check whether the law asks for consent.
- Tell staff before they connect a mailbox: colleagues who can see a contact can
  read its emails, unless the conversation is marked private
  ([DES-0012](../designs/DES-0012-mailbox-two-way-email.md)).

## What is kept, and for how long

| Data                                                       | Kept                                                                                                                                                     |
| ---------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Contacts, deals, quotes, invoices, payments, jobs          | Until somebody deletes or erases them; a deleted contact is erased after 30 days                                                                         |
| Notes, calls, messages to customers                        | As long as their contact or deal; the texts of messages are encrypted in the database                                                                    |
| Service reminders, with the vehicle                        | As long as the contact; deleted when it is erased                                                                                                        |
| Sign-in links to the customer portal, with the address     | Up to two days after the link ran out                                                                                                                    |
| Photos and signatures of jobs                              | As long as the job; deleted when the contact is erased                                                                                                   |
| Positions of addresses on the map                          | 29 days, without the address or a name, also after erasing the contact                                                                                   |
| Emails of connected mailboxes                              | As long as their contact, also after disconnecting; texts and addresses are encrypted in the database. Received files are not copied, only listed        |
| WhatsApp and Messenger chats, with photos and files        | As long as the contact; texts are encrypted in the database. Deleted when the contact is erased. The first message of a new lead is also in its timeline |
| AI summaries of deals                                      | Until written again, encrypted in the database; deleted when the contact is erased. Drafts are not kept                                                  |
| Which conversion events were sent to Meta                  | As long as the deal, without customer data                                                                                                               |
| When an email of the CRM was first opened, and how often   | As long as the message; can be switched off under Admin, Reviews and tracking                                                                            |
| Whether an email arrived, came back or was marked as spam  | As long as the message                                                                                                                                   |
| Email addresses that take no email                         | Until the address is allowed again or the contact is erased                                                                                              |
| Calls through the phone service                            | The record behind a call 90 days, or until the contact is erased; the entry on the timeline as long as the contact or deal                               |
| Phone number of a user                                     | Until the user removes it                                                                                                                                |
| Who unsubscribed from follow-up emails                     | For ever, as a hash of the address and phone number, so an erased customer is not written to again                                                       |
| Who agreed to marketing emails, how and when               | As long as the contact, with the address, also after withdrawing, as proof; deleted when it is erased                                                    |
| What a lead sent (with IP address and browser)             | 365 days; refused ones (spam, invalid) 30 days                                                                                                           |
| What a visitor typed in a form they did not send           | Only when they ticked the box that asks. 30 minutes, then it becomes a lead; what was typed is deleted from the inbound log after 30 days                |
| Name, time, IP address and browser of a quote's acceptance | As long as the quote; IP address and browser go when the contact is erased                                                                               |
| Messages of outside services (webhooks), encrypted         | 30 days when handled, 90 days otherwise                                                                                                                  |
| Alerts to staff                                            | 90 days after creation when read, 180 days at most                                                                                                       |
| Files of exports and imports                               | 7 days                                                                                                                                                   |
| Automation log                                             | Finished steps 90 days                                                                                                                                   |
| Failed background jobs                                     | 30 days                                                                                                                                                  |
| Audit log (old and new values, IP address of staff)        | For ever; only erasing a contact removes names and values from its entries                                                                               |

These times are part of the code, not settings. They only work while the
scheduler runs ([queue workers and the scheduler](queue-workers-and-scheduler.md)).

## Steps

### Prepare the disclosure of a client

1. Go through the first table and note which services this client uses.
2. Ask the hosting, email and storage providers in which country they keep the
   data. For the first client it has to be Australia where possible (ADR-0007).
3. Give the client both tables of this guide for their privacy notice.
4. Ask for the address of that notice. Link it on their website next to each
   form; the CRM adds no link of its own.
5. When a form keeps what visitors did not finish (Admin > Lead sources), say so in
   the notice: what is kept, why, and that they can ask to have it deleted. Check the
   text next to the box with the client.
6. Agree who answers data requests and who may export contacts
   (`contacts.contact.export`).

### Show somebody their data

1. Check that the person is who they say.
2. Search for their name, email address and phone number. Look at the possible
   duplicates too.
3. Export the contacts list, filtered to this person. The file has the columns
   shown in the list, which can include custom fields, but no notes or messages.
4. Open the contact and each of their deals for the rest: timeline, quotes,
   invoices, payments and jobs. Download the PDFs there.

### Correct data

1. Change the contact. Quotes and invoices that were already issued keep the old
   details on purpose; issue new ones when they have to change.
2. The audit log keeps the value from before the correction, until the contact is
   erased.

### Delete a contact made by mistake

1. A contact without deals, quotes, invoices, messages, chats, emails and jobs can be
   deleted on its page. It disappears from every page and list.
2. After 30 days the scheduler erases its personal data for good. The same happens
   to a contact that was merged into another one.

### Erase somebody's personal data

For a person who asks to be forgotten. It cannot be undone. Owners and Admins may
do it; an Owner can give other roles the right "Erase personal data".

1. Check that the person is who they say, and that the client has no legal reason
   to keep the data.
2. Finish what is open: mark deals as won or lost, record or void unpaid invoices,
   cancel planned jobs. The page names what is left.
3. Look at the possible duplicates on the contact page. Merge them, or erase each
   of them.
4. Open the contact, choose **Erase personal data**, confirm your password, read
   what goes and what stays, and type the name of the contact.
5. Write down the number of the contact in a list outside the CRM.
6. Work through the list "Still to do outside the CRM" on the page: mailboxes,
   payment provider, ad platform, email provider, exported files.

What stays: accepted quotes, issued and void invoices and payments, with the name
of the customer. Deals, jobs and messages stay as rows without the person, so that
reports keep their numbers. The full list is in
[DES-0013](../designs/DES-0013-erase-personal-data.md).

## Gotchas

- **After [restoring a backup](backups.md), erase again.** The backup still has everybody who was
  erased since it was made; use the list of contact numbers from step 5.
- A person who comes back after erasing is a new contact. The CRM keeps nothing to
  recognise them by.
- An email conversation with two contacts is deleted as a whole when one of them is
  erased.
- A name that staff typed into the record of somebody else is not found.
- Personal data is also in backups, which are kept for 8 weeks, and in the mailboxes of the client's staff.
- An export file leaves the CRM: whoever downloads it has to look after it.
- Never put customer data on the staging server.
