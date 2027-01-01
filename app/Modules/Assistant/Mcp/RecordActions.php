<?php

namespace App\Modules\Assistant\Mcp;

use App\Modules\Assistant\Data\AdminAction;
use App\Modules\Assistant\Enums\ActionKind;

/**
 * The actions of the core modules on everyday records, such as contacts,
 * deals and invoices, by route name.
 *
 * Every route for signed-in people outside `/admin` is listed here or in
 * `LEFT_OUT`; `CoreActionsTest` fails for a new route that is in neither.
 * How to add one: docs/guides/add-an-action-for-claude.md.
 */
final class RecordActions
{
    use DescribesActions;

    private const string FILE = 'A file to download in the browser.';

    private const string WRITES_ITSELF = 'Sends the record to another AI service, which costs money. Claude can read it and write this itself.';

    private const string LOGIN = 'The login of the person, which they change themselves.';

    private const string READER = 'Charges a card on a reader, with the customer and a person of the staff next to it.';

    /**
     * Routes Claude cannot use, and why.
     */
    public const array LEFT_OUT = [
        'contacts.export' => self::FILE,
        'deals.export' => self::FILE,
        'quotes.export' => self::FILE,
        'quotes.pdf' => self::FILE,
        'invoices.export' => self::FILE,
        'invoices.pdf' => self::FILE,
        'credit-notes.export' => self::FILE,
        'credit-notes.pdf' => self::FILE,
        'credit-notes.show' => 'Only leads to the invoice, which has its credit notes.',
        'catalogue.items.export' => self::FILE,
        'reporting.reports.export' => self::FILE,
        'reporting.ad-spend.export' => self::FILE,
        'communications.emails.attachment' => self::FILE,
        'communications.chats.file' => self::FILE,
        'scheduling.dispatch.map' => 'A map for the browser. The dispatch board has the same jobs with their addresses.',
        'scheduling.bookings.photos.show' => self::FILE,
        'scheduling.bookings.signature.show' => self::FILE,
        'payments.reader.store' => self::READER,
        'payments.reader.check' => self::READER,
        'payments.reader.cancel' => self::READER,
        'scheduling.bookings.signature.store' => 'The customer signs on the screen of the technician.',
        'platform.exports.download' => self::FILE,
        'platform.imports.report' => self::FILE,
        'communications.emails.content' => 'The email as a web page. Its text is in the conversation.',
        'ai.deals.summary' => self::WRITES_ITSELF,
        'ai.chats.draft' => self::WRITES_ITSELF,
        'ai.emails.draft' => self::WRITES_ITSELF,
        'pipelines.board.index' => 'Only leads to the board of the default pipeline.',
        'integrations.oauth.redirect' => 'Part of a sign-in at the provider, in the browser.',
        'integrations.oauth.callback' => 'Part of a sign-in at the provider, in the browser.',
        'notifications.push-subscriptions.store' => 'Belongs to the browser that gets the notifications.',
        'notifications.push-subscriptions.destroy' => 'Belongs to the browser that gets the notifications.',
        'profile.edit' => self::LOGIN,
        'profile.update' => self::LOGIN,
        'security.edit' => self::LOGIN,
        'user-password.update' => self::LOGIN,
    ];

    /**
     * What the address of every list takes (`ListQuery`).
     */
    private const array LIST = [
        'search' => 'optional; text to look for, when "searchable" is true in listSchema',
        'filters' => 'optional; list of {"filter", "operator", "value"}. The filters, their operators and options are in listSchema.filters; "value" is a list for "any of" operators and [from, to] for between. An empty text shows the list without its default filters',
        'sort' => 'optional; column key, with "-" before it for descending',
        'columns' => 'optional; column keys from listSchema.columns, separated by commas',
        'view' => 'optional; id of a saved view',
        'cursor' => 'optional; the cursor of the next page, from rows.next_page_url',
    ];

    private const string LIST_HINT = 'Ask for only ["rows"] once you know the filters.';

    private const string TARGET = '"target" is pipelines.deal or contacts.contact, "id" is the id of that record.';

    /**
     * The timeline and the emails of a record are open to who may see it.
     */
    private const array TARGET_PERMISSIONS = ['pipelines.deal.view', 'contacts.contact.view'];

    private const array CUSTOM_FIELDS = [
        'custom_fields' => 'values by field key, as in customFieldLayout; those left out keep their value',
        'tags' => 'every tag the record should have; leave out to keep them',
    ];

    /**
     * @return list<AdminAction>
     */
    public static function all(): array
    {
        return [
            ...self::contacts(),
            ...self::companies(),
            ...self::deals(),
            ...self::activities(),
            ...self::quotes(),
            ...self::invoices(),
            ...self::bookings(),
            ...self::catalogue(),
            ...self::emails(),
            ...self::chats(),
            ...self::general(),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function contacts(): array
    {
        $area = 'Contacts';
        $merge = ['contacts.contact.merge'];
        $erase = ['contacts.contact.erase'];

        return [
            self::read('contacts.index', $area, 'List the contacts. '.self::LIST_HINT, self::LIST, ['contacts.contact.view']),
            self::read('contacts.show', $area, 'Read one contact with its deals and other panels, custom fields and possible duplicates.', permissions: ['contacts.contact.view']),
            self::change('contacts.store', $area, 'Add a contact. For a new enquiry use leads.deals.store, which adds the contact and a deal.', ['company_id' => 'id of the company it works for', ...self::CUSTOM_FIELDS], ['contacts.contact.create']),
            self::change('contacts.update', $area, 'Change a contact.', ['company_id' => 'id of the company it works for, null for none; leave out to keep it', ...self::CUSTOM_FIELDS], ['contacts.contact.update']),
            self::sensitive('contacts.destroy', $area, 'Delete a contact that has no deals.', permissions: ['contacts.contact.delete']),
            self::sensitive('communications.contacts.marketing', $area, 'Switch follow-up emails and SMS to a contact off, or on again: review requests, service reminders, email sequences and win-back emails. Switch them on only when the customer asked for it.', ['allowed' => 'required; true or false'], ['contacts.contact.update']),
            self::sensitive('communications.contacts.consent.store', $area, 'Note that a contact agreed to marketing emails, or to marketing SMS, so that campaigns can write to them. One is no consent to the other. Only when the customer said so.', ['channel' => 'email or sms; email when left out', 'wording' => 'required; how the customer agreed, for example "Asked on the phone"; at most 500 characters'], ['contacts.contact.update']),
            self::sensitive('communications.contacts.consent.destroy', $area, 'Remove the consent of a contact to marketing emails, or to marketing SMS. Campaigns no longer write to them that way.', ['channel' => 'email or sms; email when left out'], permissions: ['contacts.contact.update']),
            self::sensitive('communications.contacts.bounced-email.destroy', $area, 'Let the CRM write to the email address of a contact again after emails came back. Only when the person says that the address works. Nothing is sent again by itself.', permissions: ['contacts.contact.update']),
            self::sensitive('portal.email.approve', $area, 'Open the customer portal for the new email address of a contact. Only when the person confirms that the address is the customer\'s own: whoever reads it sees the quotes, invoices and bookings.', ['email' => 'required; the new address, as the contact page shows it']),
            self::read('contacts.merge.show', $area, 'Compare two contacts before merging them, and see what would move.', permissions: $merge),
            self::sensitive('contacts.merge', $area, 'Merge another contact into this one. Cannot be undone.', [
                'contact' => 'id of the contact that goes away',
                'fields' => 'by field, the contact whose value stays',
                'custom_fields' => 'the same, by custom field key',
            ], $merge),
            self::read('contacts.erase.show', $area, 'See what erasing the personal data of a contact would remove and keep.', permissions: $erase),
            self::sensitive('contacts.erase', $area, 'Erase the personal data of a contact for good, also in its deals, emails and other records. Cannot be undone.', [
                'name' => 'the full name of the contact, as a check',
            ], $erase),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function companies(): array
    {
        $area = 'Companies';
        $view = ['contacts.company.view'];
        $update = ['contacts.company.update'];
        $asset = [
            'identifier' => 'required; what tells it apart, such as a registration. assetLabels says what it is called',
            'name' => 'a short description',
            'custom_fields' => 'values by field key, as in assetFieldLayout; those left out keep their value',
        ];

        return [
            self::read('companies.index', $area, 'List the companies. '.self::LIST_HINT, self::LIST, $view),
            self::read('companies.show', $area, 'Read one company with its contacts, its assets such as vehicles, payment terms, unpaid invoices and deals.', permissions: $view),
            self::change('companies.store', $area, 'Add a company. Then add its contacts with companies.contacts.store and its payment terms with companies.terms.', self::CUSTOM_FIELDS, ['contacts.company.create']),
            self::change('companies.update', $area, 'Change the details of a company.', self::CUSTOM_FIELDS, $update),
            self::sensitive('companies.terms', $area, 'Set the payment terms of a company. Invoices issued from now on get the new due date.', [
                'payment_due_days' => 'days until an invoice is due; null for the general payment terms',
                'credit_limit' => 'an amount; null for no limit. The CRM warns above it and blocks nothing',
                'is_on_hold' => 'true to warn on its deals not to start new work',
            ], ['contacts.company.terms']),
            self::sensitive('companies.destroy', $area, 'Delete a company that has no contacts.', permissions: ['contacts.company.delete']),
            self::change('companies.contacts.store', $area, 'Say that a contact works for this company. It leaves the company it worked for before.', ['contact_id' => 'required; id of the contact'], ['contacts.contact.update']),
            self::sensitive('companies.contacts.destroy', $area, 'Take a contact out of its company. The contact stays.', permissions: ['contacts.contact.update']),
            self::change('companies.assets.store', $area, 'Add an asset, such as a vehicle, to a company.', $asset, $update),
            self::change('companies.assets.update', $area, 'Change an asset of a company.', $asset, $update),
            self::sensitive('companies.assets.archive', $area, 'Take an asset of a company out of use. Its deals keep it.', permissions: $update),
            self::change('companies.assets.unarchive', $area, 'Take an asset of a company back into use.', permissions: $update),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function deals(): array
    {
        $area = 'Deals';
        $view = ['pipelines.deal.view'];
        $update = ['pipelines.deal.update'];

        return [
            self::read('deals.index', $area, 'List the deals, with the active pipelines and their stages. '.self::LIST_HINT, self::LIST, $view),
            self::read('deals.show', $area, 'Read one deal with its stage history and panels: quotes, invoices, bookings and more. Ask for only ["assignment"] to see who it can be given to.', permissions: $view),
            self::read('pipelines.board.show', $area, 'Read the board of a pipeline: its stages in order and the deals in each.', permissions: $view),
            self::read('pipelines.board.column', $area, 'Read more deals of one stage of the board.', ['cursor' => 'optional; the cursor of the next page, from the board'], $view),
            self::sensitive('leads.deals.store', $area, 'Add a deal, as an enquiry entered by hand. Give "contact_id", or the details of a new contact. A recent open deal of the same contact may take the entry instead of a new one. Colleagues may get an alert, and an email sequence of the first stage may write to the customer.', [
                ...self::CUSTOM_FIELDS,
                'value' => 'an amount',
                'message' => 'what the customer asked',
                'apply_assignment_rules' => 'true to let the assignment rules choose the owner; otherwise it is yours',
            ], ['pipelines.deal.create']),
            self::change('deals.update', $area, 'Change the title, value, priority, custom fields and tags of a deal.', self::CUSTOM_FIELDS, $update),
            self::change('deals.assets', $area, 'Say which assets of the customer\'s company, such as vehicles, a deal is about. Issued invoices name them.', ['asset_ids' => 'ids of every asset the deal should have, from the panel pipelines.deal_company'], $update),
            self::change('deals.owner', $area, 'Give a deal to another owner and team, with its quotes, invoices and bookings. Send both; null for none. You may lose sight of the deal.', permissions: ['pipelines.deal.assign']),
            self::sensitive('deals.stage', $area, 'Move an open deal to another open stage of its pipeline. An email sequence of the new stage may write to the customer.', permissions: $update),
            self::sensitive('deals.pipeline', $area, 'Move an open deal to another pipeline. An email sequence of its new stage may write to the customer.', permissions: $update),
            self::sensitive('deals.won', $area, 'Close a deal as won. Cannot be undone. Depending on the settings, an invoice is made and emailed to the customer.', permissions: $update),
            self::read('deals.lost-reasons', $area, 'List the reasons to choose from for a lost deal.', permissions: $update),
            self::sensitive('deals.lost', $area, 'Close a deal as lost. Cancels its booked jobs, and the customer may get a message about that. The customer may get a win-back email weeks later.', permissions: $update),
            self::sensitive('deals.reopen', $area, 'Open a lost deal again, in one of its openStages. An email sequence of that stage may write to the customer.', permissions: ['pipelines.deal.reopen']),
            self::sensitive('deals.destroy', $area, 'Delete a deal. Cancels its quotes and booked jobs and discards its draft invoices; the customer may get a message.', permissions: ['pipelines.deal.delete']),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function activities(): array
    {
        $area = 'Tasks and timeline';
        $view = ['activities.task.view'];
        $task = [
            'type' => 'a type from activities.tasks.options',
            'owner_id' => 'user id of who does it, from activities.tasks.options',
            'context_type' => 'pipelines.deal or contacts.contact, with "context_id"; null for none',
        ];

        return [
            self::read('activities.tasks.index', $area, 'Read your own tasks: late, today and coming.', permissions: $view),
            self::read('activities.tasks.all', $area, 'List every task you can see. '.self::LIST_HINT, self::LIST, $view),
            self::read('activities.tasks.show', $area, 'Read one task.', permissions: $view),
            self::read('activities.tasks.options', $area, 'Read the task types and the users a task can be for.', permissions: ['activities.task.create', 'activities.task.update']),
            self::read('activities.timeline.tasks.index', $area, 'Read the open tasks of a record. '.self::TARGET, permissions: self::TARGET_PERMISSIONS),
            self::change('activities.tasks.store', $area, 'Add a task. Its owner may get a notification.', $task, ['activities.task.create']),
            self::change('activities.tasks.update', $area, 'Change a task.', $task, ['activities.task.update']),
            self::change('activities.tasks.complete', $area, 'Mark a task done.', permissions: [...$view, 'activities.task.update']),
            self::change('activities.tasks.cancel', $area, 'Cancel a task.', permissions: ['activities.task.update']),
            self::sensitive('activities.tasks.destroy', $area, 'Delete a task.', permissions: ['activities.task.delete']),
            self::read('activities.timeline.index', $area, 'Read the timeline of a record: notes, calls, emails, changes. '.self::TARGET, ['cursor' => 'optional; the cursor of the next page'], self::TARGET_PERMISSIONS),
            self::change('activities.timeline.notes.store', $area, 'Add a note to a record. '.self::TARGET, permissions: self::TARGET_PERMISSIONS),
            self::change('activities.notes.update', $area, 'Change a note.', permissions: self::TARGET_PERMISSIONS),
            self::sensitive('activities.notes.destroy', $area, 'Delete a note.', permissions: self::TARGET_PERMISSIONS),
            self::change('activities.timeline.calls.store', $area, 'Log a call with the customer. It makes no call. '.self::TARGET, permissions: self::TARGET_PERMISSIONS),
            self::sensitive('activities.timeline.phone-calls.store', $area, 'Call the customer of a record: the person\'s own phone rings first, then the customer\'s. Needs a connected phone service and the person\'s number in their profile. '.self::TARGET, permissions: self::TARGET_PERMISSIONS),
            self::sensitive('activities.calls.destroy', $area, 'Delete a logged call.', permissions: self::TARGET_PERMISSIONS),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function quotes(): array
    {
        $area = 'Quotes';
        $view = ['quotes.quote.view'];
        $update = ['quotes.quote.update'];
        $send = ['quotes.quote.send'];
        $message = ['message' => 'a personal text in the email'];
        $promotions = ['applies_promotions' => 'optional; false gives no promotions. A line with a discount of its own, also 0 percent, gets none either'];

        return [
            self::read('quotes.index', $area, 'List the quotes. '.self::LIST_HINT, self::LIST, $view),
            self::read('quotes.show', $area, 'Read one quote with its lines, totals, versions and what can be done with it.', permissions: $view),
            self::read('quotes.edit', $area, 'Read a draft quote as its form has it, with the tax rates to choose from.', permissions: $update),
            self::change('quotes.store', $area, 'Add an empty draft quote to an open deal. Fill it with quotes.update.', permissions: ['quotes.quote.create']),
            self::change('quotes.update', $area, 'Save a draft quote. "lines" replaces every line; keep the "id" of a line that stays. Promotions that run today are applied by themselves.', [...$promotions, ...self::lineFields()], $update),
            self::read('quotes.calculate', $area, 'Work out the totals of a draft without saving it. Takes the fields of quotes.update.', ['quote_id' => 'required; id of the draft', ...$promotions, ...self::lineFields()], $update),
            self::sensitive('quotes.send', $area, 'Send a draft quote to the customer by email. It can no longer be changed.', $message, $send),
            self::sensitive('quotes.resend', $area, 'Email a sent quote to the customer again.', $message, $send),
            self::change('quotes.revise', $area, 'Make a new draft version of a sent quote. The customer notices nothing until it is sent.', permissions: $update),
            self::sensitive('quotes.cancel', $area, 'Cancel a quote. The customer can no longer accept it. Cannot be undone.', permissions: $update),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function invoices(): array
    {
        $area = 'Invoices and payments';
        $view = ['billing.invoice.view'];
        $update = ['billing.invoice.update'];
        $credit = ['billing.credit_note.issue'];
        $amounts = ['amounts' => 'object with the amount to credit with tax, a text such as "27.50", by the "id" of the invoice line; at most "left" of that line in credit-notes.create'];

        return [
            self::read('invoices.index', $area, 'List the invoices. '.self::LIST_HINT, self::LIST, $view),
            self::read('invoices.show', $area, 'Read one invoice with its lines, totals, credit notes, payments, refunds, history and what can be done with it.', permissions: $view),
            self::read('invoices.edit', $area, 'Read a draft invoice as its form has it, with the tax rates to choose from.', permissions: $update),
            self::change('invoices.store', $area, 'Make a draft invoice for a deal, from its accepted quote when there is one.', permissions: ['billing.invoice.create']),
            self::change('invoices.update', $area, 'Save a draft invoice. "lines" replaces every line; keep the "id" of a line that stays.', self::lineFields(), $update),
            self::read('invoices.calculate', $area, 'Work out the totals of a draft without saving it. Takes the fields of invoices.update.', self::lineFields(), $update),
            self::sensitive('invoices.destroy', $area, 'Discard a draft invoice.', permissions: $update),
            self::sensitive('invoices.issue', $area, 'Issue a draft invoice: it gets its number and date and can no longer be changed.', permissions: ['billing.invoice.issue']),
            self::sensitive('invoices.send', $area, 'Send an issued invoice to the customer by email.', ['message' => 'a personal text in the email'], ['billing.invoice.send']),
            self::sensitive('invoices.void', $area, 'Void an issued invoice that has no payment and no credit note. Cannot be undone.', permissions: ['billing.invoice.void']),
            self::read('credit-notes.index', $area, 'List the credit notes, with the tax taken back. '.self::LIST_HINT, self::LIST, $view),
            self::read('credit-notes.create', $area, 'Read what is left to credit on each line of an issued invoice.', permissions: $credit),
            self::read('credit-notes.calculate', $area, 'Work out the tax and totals of a credit note, and what the customer then has to pay, without saving it. A "balanceAfter" below zero is what they get back.', $amounts, $credit),
            self::sensitive('credit-notes.store', $area, 'Issue a credit note on an issued or paid invoice. It lowers what the customer owes and cannot be changed. It gives no money back; payments.refund does that.', [
                'reason' => 'text; the customer reads it on the credit note',
                ...$amounts,
            ], $credit),
            self::sensitive('credit-notes.send', $area, 'Send a credit note to the customer by email. Its id is in "creditNotes" of invoices.show.', ['message' => 'a personal text in the email'], ['billing.invoice.send']),
            self::sensitive('credit-notes.void', $area, 'Void a credit note that was made by mistake, so the customer owes the amount again. Cannot be undone.', permissions: ['billing.credit_note.void']),
            self::sensitive('payments.store', $area, 'Record a payment that was received for an invoice. It takes no money.', [
                'amount' => 'an amount, at most what is still due',
                'method' => 'bank_transfer, cash, card_terminal, cheque or other',
                'date' => 'YYYY-MM-DD, not in the future',
                'send_receipt' => 'true emails a receipt to the customer',
            ], ['payments.payment.record']),
            self::sensitive('payments.reverse', $area, 'Undo a payment that was recorded by mistake.', permissions: ['payments.payment.reverse']),
            self::sensitive('payments.refund', $area, 'Give a customer money back on a payment, at most what they have to get back after a credit note. With "online" real money goes back at once and it cannot be undone; the other ways only record a refund that was already paid.', [
                'amount' => 'an amount, at most "refund.maximum" of the payment in invoices.show',
                'method' => 'one of "refund.methods" of the payment in invoices.show',
                'date' => 'YYYY-MM-DD, not in the future; not for online',
                'reference' => 'optional; text that finds the refund at the bank',
            ], ['payments.refund.create']),
            self::sensitive('payments.refunds.undo', $area, 'Undo a refund that was recorded by hand by mistake. It moves no money.', permissions: ['payments.refund.create']),
            self::sensitive('payments.refunds.acknowledge', $area, 'Confirm that a refund made at the payment provider was seen.', permissions: ['payments.refund.acknowledge']),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function bookings(): array
    {
        $area = 'Bookings';
        $reminder = ['contacts.contact.update'];
        $view = ['scheduling.booking.view'];
        $update = ['scheduling.booking.update'];
        $from = ['from' => 'optional; YYYY-MM-DD, the first day to show'];
        $slot = [
            'technician_id' => 'a "technicianId" from "choices.free"',
            'date' => 'a day with a free window, from "choices.free"',
            'window' => '"start" of the first window, from "choices.days"; "index" in "choices.free" is its place in the windows of that day, from 0',
            'windows' => 'how many windows in a row',
        ];

        return [
            self::read('scheduling.calendar', $area, 'Read the calendar of booked jobs by technician.', [
                'view' => 'optional; week or day',
                'date' => 'optional; YYYY-MM-DD',
                'technicians' => 'optional; list of technician ids, as in the calendar',
                'cancelled' => 'optional; true to show cancelled jobs too',
            ], $view),
            self::read('scheduling.dispatch', $area, 'Read one day by technician: jobs in order, vehicles, a link to the route in Google Maps, and when they are away.', ['date' => 'optional; YYYY-MM-DD, today by default'], $update),
            self::change('scheduling.bookings.dispatch', $area, 'Give a job to another technician or vehicle at the time it has. The technicians are told, the customer is not.', ['technician_id' => 'required; the id of the technician on the dispatch board', 'vehicle_id' => 'optional; a value from board.vehicles. Without it the usual vehicle of the technician'], $update),
            self::read('scheduling.my-jobs', $area, 'Read your own jobs as a technician, for today and the week after, with those done today and those that are late.', permissions: $view),
            self::read('scheduling.service-reminders.index', $area, 'List the next services of what customers own, such as their vehicles: when each is due, whether the customer got an email and whether a job is booked.', ['show' => 'optional; due (overdue or within 30 days, the default), later or closed'], $reminder),
            self::sensitive('scheduling.service-reminders.store', $area, 'Enter when a vehicle of a contact is due for service. The customer gets an email before that day.', [
                'due_on' => 'required; YYYY-MM-DD, after today',
                'company_asset_id' => 'id of an asset of its company, from the panel scheduling.service_reminders of contacts.show; or give "vehicle"',
                'vehicle' => 'such as the registration, when it is not an asset of a company',
            ], $reminder),
            self::sensitive('scheduling.service-reminders.update', $area, 'Move the day a service is due. The customer gets an email before the new day, also when they had one before.', ['due_on' => 'required; YYYY-MM-DD, after today'], $reminder),
            self::sensitive('scheduling.service-reminders.dismiss', $area, 'Close a service reminder that is no longer needed. Cannot be undone, but a new one can be added.', permissions: $reminder),
            self::read('scheduling.bookings.create', $area, 'Read the free windows and technicians for booking a job from a deal, and the address it starts with.', $from, ['scheduling.booking.create']),
            self::sensitive('scheduling.bookings.store', $area, 'Book a job for a deal. The customer may get a confirmation and reminders.', $slot, ['scheduling.booking.create']),
            self::read('scheduling.bookings.show', $area, 'Read one booked job.', permissions: $view),
            self::change('scheduling.bookings.update', $area, 'Change the address and notes of a booked job.', permissions: $update),
            self::read('scheduling.bookings.time.edit', $area, 'Read the free windows for moving a booked job.', $from, $update),
            self::sensitive('scheduling.bookings.time.update', $area, 'Move a booked job to another time or technician. The customer may get a message.', $slot, $update),
            self::sensitive('scheduling.bookings.cancel', $area, 'Cancel a booked job. The customer may get a message.', ['reason' => 'optional; text'], $update),
            self::sensitive('scheduling.bookings.leave', $area, 'Say that the technician is on the way to a job, from its day on. The customer may get an email with the expected arrival. Cannot be undone.', ['minutes' => 'optional; how many minutes the way takes, 5 to 240. Without it the customer is told no time'], ['scheduling.booking.complete']),
            self::sensitive('scheduling.bookings.complete', $area, 'Mark a booked job done. Cannot be undone. Depending on the settings, an invoice is made and emailed to the customer, who may also get a review request the next day and a reminder before the next service.', ['note' => 'optional; text. Required when sheet.missing of the job names something: it says why that is missing'], ['scheduling.booking.complete']),
            self::change('scheduling.bookings.checklist.update', $area, 'Tick an item of the checklist of a job, or take the tick away.', ['label' => 'required; the text of the item, from sheet.checklist of the job', 'is_done' => 'required; true or false'], ['scheduling.booking.complete']),
            new AdminAction('scheduling.bookings.photos.store', ActionKind::Upload, $area, 'Add a photo to a job that is not done yet. PNG, WebP or JPEG up to 2 MB.', permissions: ['scheduling.booking.complete']),
            self::sensitive('scheduling.bookings.photos.destroy', $area, 'Delete a photo of a job that is not done yet.', permissions: ['scheduling.booking.complete']),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function catalogue(): array
    {
        $area = 'Catalogue';
        $view = ['catalogue.item.view'];
        $update = ['catalogue.item.update'];
        $fields = ['sell_price' => 'an amount', 'custom_fields' => self::CUSTOM_FIELDS['custom_fields']];
        $promotion = [
            'buy_quantity' => 'for buy_pay: a whole number, as text',
            'pay_quantity' => 'for buy_pay: how many of those are paid for, as text',
            'amount_off' => 'for amount_off: the amount off each unit',
            'percent' => 'for first_order: a percentage, as text',
            'scope' => 'which items it is for; first_order is always for the whole quote',
            'item_ids' => 'for the scope items: ids of catalogue items',
            'ends_on' => 'the last day; null for none',
        ];
        $price = ['filters' => 'the filters of catalogue.items.index that choose the items; [] for all', 'value' => 'a number, as text'];

        return [
            self::read('catalogue.items.index', $area, 'List the products and services, with the tax rates and the latest price change. '.self::LIST_HINT, self::LIST, $view),
            self::read('catalogue.items.search', $area, 'Find active items for a line of a quote or invoice.', ['search' => 'optional; part of a name or SKU'], $view),
            self::read('catalogue.items.show', $area, 'Read one item.', permissions: $view),
            self::change('catalogue.items.store', $area, 'Add an item.', $fields, $update),
            self::change('catalogue.items.update', $area, 'Change an item. Quotes and invoices that have it stay as they are.', $fields, $update),
            self::sensitive('catalogue.items.archive', $area, 'Archive an item. It is no longer offered for new lines.', permissions: $update),
            self::change('catalogue.items.unarchive', $area, 'Restore an archived item.', permissions: $update),
            self::change('catalogue.items.stock', $area, 'Change how many of a product are on hand. The first count starts counting its stock. Issued invoices take their products off by themselves.', [
                'kind' => 'count (the new quantity on hand), received (adds) or removed (takes off)',
                'quantity' => 'a number, as text',
                'note' => 'optional; why',
                'low_at' => 'optional; the quantity from which the stock counts as low; leave it out to keep it',
            ], ['catalogue.stock.update']),
            self::change('catalogue.items.stock.stop', $area, 'Stop counting the stock of a product and forget how many are on hand. Its history stays.', permissions: ['catalogue.stock.update']),
            self::read('catalogue.promotions.index', $area, 'List the promotions with their days and whether they run today.', permissions: $view),
            self::sensitive('catalogue.promotions.store', $area, 'Add a promotion. From its first day it lowers the price of every draft quote it fits, when that is saved.', $promotion, ['catalogue.promotion.update']),
            self::sensitive('catalogue.promotions.update', $area, 'Change a promotion, or switch it off with is_active. Quotes that were sent keep their price.', $promotion, ['catalogue.promotion.update']),
            self::read('catalogue.price-changes.preview', $area, 'Show what a change of many prices at once would do, without doing it.', $price, $update),
            self::sensitive('catalogue.price-changes.store', $area, 'Change many prices at once. Preview it first.', $price, $update),
            self::sensitive('catalogue.price-changes.resume', $area, 'Go on with a price change that stopped halfway.', permissions: $update),
        ];
    }

    /**
     * The mailbox routes for writing have a `can:` middleware of their own.
     *
     * @return list<AdminAction>
     */
    private static function emails(): array
    {
        $area = 'Emails';
        $limit = ['limit' => 'optional; how many to read'];
        $email = [
            'key' => 'a new UUID for each email; the same key again sends nothing',
            'to' => 'email addresses, separated by commas',
        ];

        return [
            self::read('communications.emails.index', $area, 'List the email conversations of a record, and whether you can write from here. '.self::TARGET, $limit, self::TARGET_PERMISSIONS),
            self::read('communications.emails.threads.show', $area, 'Read an email conversation.', $limit, self::TARGET_PERMISSIONS),
            self::read('communications.emails.template', $area, 'Read a template filled in for a record, to start an email with. '.self::TARGET),
            self::sensitive('communications.emails.store', $area, 'Send an email from your own mailbox about a record. '.self::TARGET, $email),
            self::sensitive('communications.emails.threads.answer', $area, 'Answer an email conversation from your own mailbox.', $email),
            self::change('communications.emails.threads.move', $area, 'Move a conversation to another deal or contact.', [
                'type' => 'pipelines.deal or contacts.contact; null for none',
                'id' => 'id of that record; null for none',
            ], self::TARGET_PERMISSIONS),
            self::sensitive('communications.emails.threads.private', $area, 'Set who can read a conversation of your mailbox.', ['is_private' => 'required; true for only you, false for everybody who can see the record'], self::TARGET_PERMISSIONS),
            self::read('communications.mailbox.show', $area, 'See whether your own mailbox is connected. Connecting is done in the browser.'),
            self::sensitive('communications.mailbox.destroy', $area, 'Disconnect your own mailbox.'),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function chats(): array
    {
        $area = 'Chats';
        $use = ['communications.chat.use'];

        return [
            self::read('communications.chats.index', $area, 'List the WhatsApp and Messenger chats of the contacts you can see, the last one first. Ask for only ["list"].', [
                'filter' => 'optional; open, unread or done',
                'search' => 'optional; name, email or phone number of the customer',
                'limit' => 'optional; how many to read',
            ], $use),
            self::read('communications.chats.show', $area, 'Read a chat. "windowEndsAt" is until when any text may be sent; without it only a template, and in Messenger nothing. Ask for only ["chat"].', ['messages' => 'optional; how many of the last messages to read'], $use),
            self::read('communications.chats.templates', $area, 'List the texts Meta approved, which may be sent at any time in WhatsApp. Meta charges for them. Messenger has none.', permissions: $use),
            self::sensitive('communications.chats.reply', $area, 'Send the customer a message in the app they wrote with, WhatsApp or Messenger. Give either a text or a template with its values. Meta may charge for it.', [
                'key' => 'a new UUID for each message; the same key again sends nothing',
                'text' => 'the message; only while "windowEndsAt" of communications.chats.show is set',
                'template' => 'an object {name, language} from communications.chats.templates',
                'values' => 'a list with one text for each place of the template',
            ], $use),
            self::change('communications.chats.read', $area, 'Mark a chat as read.', ['last_message_id' => 'required; id of the last message in communications.chats.show'], $use),
            self::change('communications.chats.done', $area, 'Mark a chat as done, or open it again.', ['is_done' => 'required; true or false'], $use),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function general(): array
    {
        $area = 'General';
        $import = ['contacts.contact.import', 'leads.import.run', 'catalogue.item.update', 'reporting.ad_spend.update'];
        $spend = [
            'channel' => 'a "value" from channels of reporting.ad-spend.index',
            'campaign' => 'as the leads of the campaign name it, so that they are matched; null for spend on no campaign in particular',
            'amount' => 'in the currency of the CRM; spread evenly over the days',
        ];

        return [
            self::read('dashboard', $area, 'Read the dashboard: the figures of sales and work you may see.'),
            self::read('reporting.reports.show', $area, 'Read a report on a period, next to the period before: "sales" by owner, or "sources" by source, channel and campaign. Won value is what the won deals are worth, not the money received. With ad spend entered, "sources" also has the spend, the cost per lead and how many times the spend was won back ("ads"), for people who see all deals.', [
                'report' => '"sales" or "sources"',
                'period' => 'optional; last_week, last_30_days (the default), this_month, last_month, this_year, last_year or custom',
                'from' => 'the first day, YYYY-MM-DD; only with custom',
                'to' => 'the last day, YYYY-MM-DD; only with custom',
            ], ['reporting.report.view']),
            self::read('reporting.ad-spend.index', $area, 'List what was spent on ads, with the channels to choose from. '.self::LIST_HINT, self::LIST, ['reporting.ad_spend.view']),
            self::read('reporting.ad-spend.show', $area, 'Read one entry of ad spend.', permissions: ['reporting.ad_spend.view']),
            self::change('reporting.ad-spend.store', $area, 'Enter what was spent on ads over some days. The days of a campaign cannot be entered twice.', $spend, ['reporting.ad_spend.update']),
            self::change('reporting.ad-spend.update', $area, 'Change an entry of ad spend.', $spend, ['reporting.ad_spend.update']),
            self::sensitive('reporting.ad-spend.destroy', $area, 'Delete an entry of ad spend. It cannot be restored.', permissions: ['reporting.ad_spend.update']),
            self::read('platform.search', $area, 'Search contacts, deals and other records at once.', [
                'term' => 'required; at least 2 characters',
                'only' => 'optional; one group, by the "key" it has in the answer',
            ]),
            self::read('platform.tags.suggestions', $area, 'Find the tags in use.', ['search' => 'optional; part of a tag']),
            self::change('platform.saved_views.store', $area, 'Save filters, sorting and columns of a list as a view. "list" is listSchema.key of that list.', self::viewFields()),
            self::change('platform.saved_views.update', $area, 'Change a saved view.', self::viewFields()),
            self::sensitive('platform.saved_views.destroy', $area, 'Delete a saved view.'),
            self::read('notifications.notifications.index', $area, 'Read your notifications.', ['cursor' => 'optional; the cursor of the next page']),
            self::read('notifications.notifications.unread-count', $area, 'Count your unread notifications.'),
            self::change('notifications.notifications.read', $area, 'Mark a notification as read.'),
            self::change('notifications.notifications.read-all', $area, 'Mark all your notifications as read.'),
            self::read('notifications.preferences.edit', $area, 'Read which notifications you get and how.'),
            self::change('notifications.preferences.update', $area, 'Change which notifications you get. Only those given are changed.'),
            self::read('platform.imports.index', $area, 'List your CSV imports and what can be imported.', permissions: $import),
            new AdminAction('platform.imports.store', ActionKind::Upload, $area, 'Upload a CSV file to import, up to 2 MB here. Nothing is imported until platform.imports.start.', ['importer' => 'a key from platform.imports.index'], $import),
            self::read('platform.imports.show', $area, 'Read an import: the columns of its file and the fields to match them with, or how far it is.', permissions: $import),
            self::sensitive('platform.imports.start', $area, 'Start an import. It adds or changes many records at once and cannot be undone.', [
                'mapping' => 'the field key of each column, by the position of the column from 0; null to leave it out',
                'options' => 'the options from platform.imports.show',
            ], $import),
            self::sensitive('platform.imports.resume', $area, 'Go on with an import that failed halfway.', permissions: $import),
            self::sensitive('platform.imports.cancel', $area, 'Cancel an import. Rows that were already imported stay.', permissions: $import),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function lineFields(): array
    {
        return [
            'lines.*.quantity' => 'a number, as text',
            'lines.*.unit_price' => 'an amount',
            'lines.*.tax_rate_key' => 'a key from the tax rates of the edit action',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function viewFields(): array
    {
        return array_intersect_key(self::LIST, ['filters' => true, 'sort' => true, 'columns' => true]);
    }
}
