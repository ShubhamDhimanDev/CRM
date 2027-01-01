<?php

namespace App\Modules\Assistant\Mcp;

use App\Modules\Assistant\Data\AdminAction;
use App\Modules\Assistant\Enums\ActionKind;

/**
 * The admin actions of the core modules, by route name. The actions on
 * contacts, deals and other records are in `RecordActions`.
 *
 * Every route under `/admin` is listed here or in `LEFT_OUT`;
 * `CoreActionsTest` fails for a new route that is in neither.
 */
final class CoreActions
{
    use DescribesActions;

    /**
     * Routes Claude cannot use, and why.
     */
    public const array LEFT_OUT = [
        'admin.index' => 'Only redirects to the first page.',
        'platform.documents.sample' => 'A PDF to look at in the browser.',
        'integrations.accounts.index' => 'Part of a sign-in at the provider, in the browser.',
        'integrations.accounts.store' => 'Part of a sign-in at the provider, in the browser.',
        'assistant.connections.index' => 'Claude does not manage its own connections.',
        'assistant.connections.destroy' => 'Claude does not manage its own connections.',
    ];

    private const string ACTIVE = 'required; true or false';

    private const array SEQUENCE_EMAILS = [
        'stage_id' => 'required; the "value" of one of the stages of leads.email-sequences.create',
        'stops_on_reply' => 'optional; true (the default) or false',
        'emails' => 'required; a list of 1 to 10 objects {id (null for a new one), wait_value (whole number), wait_unit (hours or days, from when the deal entered the stage), send_at (09:00 or null, days only), subject, body (Markdown with merge fields)}',
    ];

    private const array CAMPAIGN_FILTERS = [
        'filters' => 'a list of objects {filter, operator, value} from the filters of communications.campaigns.create; every one has to match; empty for all customers',
    ];

    private const array SEQUENCE_PREVIEW = [
        'subject' => 'required for an email; text with merge fields',
        'body' => 'required; Markdown with merge fields',
        'record' => 'optional; id of a deal to fill it with',
    ];

    /**
     * @return list<AdminAction>
     */
    public static function all(): array
    {
        return [
            ...self::settings(),
            ...self::access(),
            ...self::customFields(),
            ...self::pipelines(),
            ...self::leads(),
            ...self::scheduling(),
            ...self::messages(),
            ...self::integrations(),
            ...self::system(),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function settings(): array
    {
        $area = 'Settings';

        return [
            self::read('admin.settings.edit', $area, 'Read one settings section. The module and section to give are listed under "settings_sections".'),
            self::change('admin.settings.update', $area, 'Save one settings section. Only the fields given are changed; a list or group is replaced as a whole.'),
            new AdminAction('platform.brand_images.store', ActionKind::Upload, $area, 'Upload the brand logo, the logo for dark mode or the app icon. "image" is logo, logo_dark or icon. PNG, WebP or JPEG up to 2 MB; the icon must be square, 512 to 2048 pixels.'),
            self::sensitive('platform.brand_images.destroy', $area, 'Remove a brand image. "image" is logo, logo_dark or icon.'),
            self::read('platform.modules.index', $area, 'List the modules, whether each is on and what it depends on.'),
            self::sensitive('platform.modules.update', $area, 'Switch a module on or off for everyone. "module" is its key.'),
            self::read('platform.numbering.index', $area, 'Read how quotes, invoices and other documents are numbered.'),
            self::sensitive('platform.numbering.update', $area, 'Change the pattern, reset period or next number of a document type. Numbers can go up but never back.'),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function access(): array
    {
        $area = 'Users and access';

        return [
            self::read('platform.users.index', $area, 'List the users with their roles and teams, and the open invitations.', [
                'search' => 'optional; part of a name or email address',
                'status' => 'optional; active or deactivated',
                'team' => 'optional; team id',
                'page' => 'optional; page number',
            ]),
            self::sensitive('platform.users.roles.update', $area, 'Replace the roles of a user. Send every role the user should have.'),
            self::sensitive('platform.users.teams.update', $area, 'Replace the teams of a user, the teams they manage and their primary team.'),
            self::sensitive('platform.users.deactivate', $area, 'Deactivate a user: they are signed out everywhere and cannot sign in.'),
            self::sensitive('platform.users.reactivate', $area, 'Let a deactivated user sign in again.'),
            self::sensitive('platform.invitations.store', $area, 'Invite a person by email. Sends the email at once.'),
            self::sensitive('platform.invitations.resend', $area, 'Send an open invitation again.'),
            self::sensitive('platform.invitations.destroy', $area, 'Revoke an open invitation.'),
            self::read('platform.teams.index', $area, 'List the teams and their members.'),
            self::change('platform.teams.store', $area, 'Add a team. "parent_id" is null for a team at the top.'),
            self::change('platform.teams.update', $area, 'Change the name and type of a team.'),
            self::sensitive('platform.teams.move', $area, 'Move a team under another one. Changes which records people see.'),
            self::sensitive('platform.teams.destroy', $area, 'Archive a team.'),
            self::read('platform.roles.index', $area, 'List the roles and the permissions of each.'),
            self::sensitive('platform.roles.store', $area, 'Add a role. It has no permissions yet.'),
            self::change('platform.roles.update', $area, 'Change the name and description of a role.'),
            self::sensitive('platform.roles.permissions.update', $area, 'Change the permissions of a role. "value" is true or false, or own, team or all for permissions about records.'),
            self::sensitive('platform.roles.two_factor.update', $area, 'Set whether a role requires two-factor login.', ['is_required' => self::ACTIVE]),
            self::sensitive('platform.roles.destroy', $area, 'Delete a role.'),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function customFields(): array
    {
        $area = 'Custom fields';

        return [
            self::read('platform.custom_fields.index', $area, 'List the custom fields of a record type, the record types and the field types. "entity" is the record type; without it, the first one.'),
            self::change('platform.custom_fields.store', $area, 'Add a custom field to a record type. The type cannot be changed later. To see the fields for a type, describe this action with that type.'),
            self::change('platform.custom_fields.update', $area, 'Change a custom field.'),
            self::change('platform.custom_fields.reorder', $area, 'Set the order of the custom fields of a record type. "fields" holds every field id in the new order.'),
            self::sensitive('platform.custom_fields.archive', $area, 'Archive a custom field. Its values are kept.'),
            self::change('platform.custom_fields.restore', $area, 'Restore an archived custom field.'),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function pipelines(): array
    {
        $area = 'Pipelines';

        return [
            self::read('pipelines.admin.index', $area, 'List the pipelines and their stages.'),
            self::change('pipelines.admin.store', $area, 'Add a pipeline.'),
            self::change('pipelines.admin.update', $area, 'Rename a pipeline.'),
            self::change('pipelines.admin.reorder', $area, 'Set the order of the pipelines.'),
            self::change('pipelines.admin.default', $area, 'Make a pipeline the default for new deals.'),
            self::sensitive('pipelines.admin.archive', $area, 'Archive a pipeline.'),
            self::change('pipelines.admin.unarchive', $area, 'Restore an archived pipeline.'),
            self::change('pipelines.admin.stages.store', $area, 'Add a stage to a pipeline.'),
            self::change('pipelines.admin.stages.update', $area, 'Change a stage.'),
            self::change('pipelines.admin.stages.reorder', $area, 'Set the order of the stages of a pipeline.'),
            self::sensitive('pipelines.admin.stages.archive', $area, 'Archive a stage.'),
            self::change('pipelines.admin.stages.unarchive', $area, 'Restore an archived stage.'),
            self::read('pipelines.lost-reasons.index', $area, 'List the reasons for losing a deal.'),
            self::change('pipelines.lost-reasons.store', $area, 'Add a lost reason.'),
            self::change('pipelines.lost-reasons.update', $area, 'Change a lost reason.'),
            self::change('pipelines.lost-reasons.reorder', $area, 'Set the order of the lost reasons.'),
            self::sensitive('pipelines.lost-reasons.archive', $area, 'Archive a lost reason.'),
            self::change('pipelines.lost-reasons.unarchive', $area, 'Restore an archived lost reason.'),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function leads(): array
    {
        $area = 'Leads';

        return [
            self::read('leads.sources.index', $area, 'List the lead sources, such as website forms and ad forms.'),
            self::read('leads.sources.create', $area, 'Read the options for a new website form: the places a field can fill, pipelines and channels.'),
            self::read('leads.sources.edit', $area, 'Read one lead source with its fields and the code for the website.'),
            self::change('leads.sources.store', $area, 'Add a website form. It starts switched off. With keep_unfinished, visitors are asked whether a form they do not finish may be kept. With finder, visitors look for products of the catalogue above the form; everybody on the website then sees their names, and with finder_prices their prices.'),
            self::change('leads.sources.update', $area, 'Change a lead source. A product finder shows the products of the catalogue to everybody on the website.'),
            self::sensitive('leads.sources.active', $area, 'Switch a lead source on or off.', ['active' => self::ACTIVE]),
            self::sensitive('leads.sources.key', $area, 'Make a new key for a website form. The old code on the website stops working.'),
            self::sensitive('leads.sources.refused', $area, 'Take in the leads this ad form refused earlier.'),
            self::sensitive('leads.sources.archive', $area, 'Archive a lead source. It stops taking in leads.'),
            self::change('leads.sources.unarchive', $area, 'Restore an archived lead source, switched off.'),
            self::change('leads.sources.ad-forms', $area, 'Look for new forms at the connected ad platforms.'),
            self::read('leads.channel-rules.index', $area, 'List the rules that decide the channel of a lead.'),
            self::change('leads.channel-rules.store', $area, 'Add a channel rule.'),
            self::change('leads.channel-rules.update', $area, 'Change a channel rule, or switch it on or off.'),
            self::change('leads.channel-rules.reorder', $area, 'Set the order of the channel rules. The first that fits counts.'),
            self::read('leads.service-areas.index', $area, 'List the service areas.'),
            self::read('leads.service-areas.show', $area, 'Read one service area.'),
            self::change('leads.service-areas.store', $area, 'Add a service area.'),
            self::change('leads.service-areas.update', $area, 'Change a service area.'),
            self::sensitive('leads.service-areas.archive', $area, 'Archive a service area.'),
            self::change('leads.service-areas.unarchive', $area, 'Restore an archived service area.'),
            self::read('leads.assignment-rules.index', $area, 'List the rules that assign new leads, and the default owner and team.'),
            self::change('leads.assignment-rules.store', $area, 'Add an assignment rule.'),
            self::change('leads.assignment-rules.update', $area, 'Change an assignment rule.'),
            self::change('leads.assignment-rules.reorder', $area, 'Set the order of the assignment rules. The first that fits counts.'),
            self::change('leads.assignment-rules.defaults', $area, 'Set who gets leads that no rule fits. Send both fields.', [
                'default_owner_id' => 'user id or null',
                'default_team_id' => 'team id or null',
            ]),
            self::change('leads.assignment-rules.active', $area, 'Switch an assignment rule on or off.', ['active' => self::ACTIVE]),
            self::sensitive('leads.assignment-rules.archive', $area, 'Archive an assignment rule.'),
            self::change('leads.assignment-rules.unarchive', $area, 'Restore an archived assignment rule, last and switched off.'),
            self::read('leads.submissions.index', $area, 'Read the inbound log: every lead that came in and what became of it.', ['cursor' => 'optional; the cursor of the next page, from its link']),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function scheduling(): array
    {
        $area = 'Scheduling';

        return [
            self::read('scheduling.technicians.index', $area, 'List the technicians with their working hours and time off.'),
            self::change('scheduling.technicians.store', $area, 'Add a technician.'),
            self::change('scheduling.technicians.update', $area, 'Change a technician.'),
            self::change('scheduling.technicians.reorder', $area, 'Set the order of the technicians.', ['order' => 'required; list of every technician id in the new order']),
            self::change('scheduling.technicians.blocks.store', $area, 'Add time off for a technician.'),
            self::change('scheduling.technicians.blocks.update', $area, 'Change time off of a technician.'),
            self::read('scheduling.vehicles.index', $area, 'List the vehicles and whose usual one each is.'),
            self::change('scheduling.vehicles.store', $area, 'Add a vehicle.'),
            self::change('scheduling.vehicles.update', $area, 'Change a vehicle. One taken out of use leaves its technicians and the jobs to come.'),
            self::sensitive('scheduling.technicians.blocks.destroy', $area, 'Delete time off of a technician.'),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function messages(): array
    {
        $area = 'Messages and automation';

        return [
            self::read('communications.templates.index', $area, 'List the message templates.'),
            self::read('communications.templates.edit', $area, 'Read the text of a template and the merge fields it may use. "channel" is email or sms.'),
            self::read('communications.templates.preview', $area, 'Show how a template text would look, without saving it.'),
            self::sensitive('communications.templates.update', $area, 'Change the text of a template. Customers receive it from then on.'),
            self::sensitive('communications.templates.active', $area, 'Switch a template on or off.', ['active' => self::ACTIVE]),
            self::read('leads.email-sequences.index', $area, 'List the email sequences: emails a customer gets while their deal stays in a stage.'),
            self::read('leads.email-sequences.create', $area, 'Read the stages a new email sequence can start in and the merge fields its emails may use.'),
            self::read('leads.email-sequences.edit', $area, 'Read an email sequence with its emails.'),
            self::read('leads.email-sequences.preview', $area, 'Show how an email of a sequence would look, without saving it.', self::SEQUENCE_PREVIEW),
            self::change('leads.email-sequences.store', $area, 'Add an email sequence. It is switched off until leads.email-sequences.active.', self::SEQUENCE_EMAILS),
            self::sensitive('leads.email-sequences.update', $area, 'Change an email sequence. Customers receive the new texts from then on. Send every email back with its id; one that is left out is removed.', self::SEQUENCE_EMAILS),
            self::sensitive('leads.email-sequences.active', $area, 'Switch an email sequence on or off. On, deals that enter its stage from then on get its emails; off cancels the emails that wait.', ['active' => self::ACTIVE]),
            self::sensitive('leads.email-sequences.remove', $area, 'Delete an email sequence and cancel its emails that wait. Cannot be undone.'),
            self::read('communications.campaigns.index', $area, 'List the campaigns: one email or SMS to many customers, with how many were sent, opened and unsubscribed.'),
            self::read('communications.campaigns.create', $area, 'Read the merge fields a campaign may use, the filters that choose the customers, and how many would get it.', ['channel' => 'email or sms; email when left out']),
            self::read('communications.campaigns.show', $area, 'Read a campaign: the draft with its filters and recipients, or what became of its messages.'),
            self::read('communications.campaigns.preview', $area, 'Show how a campaign would look, without saving it.', ['channel' => 'email or sms; email when left out', 'subject' => 'required; text with merge fields', 'body' => 'required; Markdown with merge fields']),
            self::read('communications.campaigns.audience', $area, 'Count who would get a campaign with these filters, and why others would not.', self::CAMPAIGN_FILTERS + ['channel' => 'email or sms; email when left out']),
            self::change('communications.campaigns.store', $area, 'Add the draft of a campaign. Nothing is sent until communications.campaigns.send. An SMS has no subject; every 160 characters cost another SMS.', self::CAMPAIGN_FILTERS + ['channel' => 'email or sms; email when left out; cannot be changed later']),
            self::change('communications.campaigns.update', $area, 'Change the draft of a campaign. Send every field back.', self::CAMPAIGN_FILTERS),
            self::change('communications.campaigns.copy', $area, 'Make a new draft from a campaign.'),
            self::sensitive('communications.campaigns.test', $area, 'Send a campaign to your own email address, or an SMS to the phone in your profile, with sample values.'),
            self::sensitive('communications.campaigns.send', $area, 'Send a campaign to every customer its filters find who agreed to it. Read communications.campaigns.show first and tell the person how many get it. What went out cannot be taken back; every SMS costs money.', ['scheduled_at' => 'optional; 2027-02-01T09:00 in the timezone of the CRM; leave out to send now']),
            self::sensitive('communications.campaigns.stop', $area, 'Pause a campaign that is being sent, or make a scheduled one a draft again.'),
            self::sensitive('communications.campaigns.resume', $area, 'Go on with a paused campaign. Customers get messages.'),
            self::sensitive('communications.campaigns.remove', $area, 'Delete the draft of a campaign. Cannot be undone.'),
            self::read('automation.rules.index', $area, 'List the automation rules and their steps.'),
            self::sensitive('automation.rules.update', $area, 'Change the steps of an automation rule.'),
            self::sensitive('automation.rules.active', $area, 'Switch an automation rule on or off. A rule may send messages to customers.', ['active' => self::ACTIVE]),
            self::read('automation.log.index', $area, 'Read what the automation rules did, or what is waiting.', [
                'show' => 'optional; "waiting" for steps still to come',
                'rule' => 'optional; rule id',
                'result' => 'optional; one of the results in the log',
                'cursor' => 'optional; the cursor of the next page, from its link',
            ]),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function integrations(): array
    {
        $area = 'Integrations';
        $secrets = 'Keys given here stay readable in this chat, so suggest the admin panel for them first.';

        return [
            self::read('integrations.connections.index', $area, 'List the connections to outside services and what can be connected. Keys are never shown.'),
            self::sensitive('integrations.connections.store', $area, "Connect a service. To see its fields, describe this action with that provider. {$secrets}"),
            self::sensitive('integrations.connections.update', $area, "Change a connection. A key left out keeps its value. {$secrets}"),
            self::change('integrations.connections.check', $area, 'Check a connection now. The result is in the list a moment later.'),
            self::sensitive('integrations.connections.destroy', $area, 'Disconnect a service and delete its keys.'),
            self::read('integrations.apps.edit', $area, 'Read the setup steps and addresses of a service that is connected by signing in, such as Meta, Google or Xero.'),
            self::sensitive('integrations.apps.update', $area, "Save the app details of such a service. The sign-in itself is done in the admin panel. {$secrets}"),
            self::sensitive('accounting.sync.run', $area, 'Send invoices, credit notes, payments and refunds to the accounting system now, and try those with a problem again. It runs by itself every few minutes too. Needs no fields; how it went is in the settings section accounting, sync.'),
        ];
    }

    /**
     * @return list<AdminAction>
     */
    private static function system(): array
    {
        return [
            self::read('platform.audit_logs.index', 'System', 'Read the audit log: who changed what and when.', [
                'user' => 'optional; user id',
                'type' => 'optional; record type, for example platform.user',
                'record' => 'optional; record id, together with type',
                'event' => 'optional; event key, for example platform.user.deactivated',
                'from' => 'optional; YYYY-MM-DD',
                'until' => 'optional; YYYY-MM-DD',
                'cursor' => 'optional; the cursor of the next page, from its link',
            ]),
            self::read('platform.backups.index', 'System', 'List the backups on the server, with what went wrong in the last run. They cannot be opened or restored from here.'),
            self::change('platform.backups.store', 'System', 'Make a backup now. It starts within a minute; read the list again to see it. Needs no fields.'),
            self::change('platform.backups.update', 'System', 'Choose where new backups are kept: on the server only, or also in the storage connected under Connections.', fields: ['copy_off_server' => 'required; true to also copy them there, false for the server only']),
        ];
    }
}
