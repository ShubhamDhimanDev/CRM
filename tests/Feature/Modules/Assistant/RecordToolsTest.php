<?php

use App\Models\User;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Payments\Models\Payment;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Enums\AuditSource;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\ImportRun;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Models\SavedView;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\Technician;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    useSigningKeys();
});

/** An install with a pack, so that there are pipelines, tax and opening hours. */
function installForRecords(): User
{
    test()->artisan('crm:install', [
        '--no-interaction' => true, '--pack' => 'mobile-service', '--name' => 'Test', '--legal-name' => 'Test Pty Ltd', '--locale' => 'en-AU',
        '--timezone' => 'Australia/Sydney', '--currency' => 'AUD', '--tax-label' => 'GST', '--tax-rate' => '10', '--prices-include-tax' => true,
        '--identifier-label' => 'ABN', '--identifier-value' => '1', '--owner-name' => 'Owner', '--owner-email' => 'owner@example.test',
    ])->assertSuccessful();
    Role::query()->update(['requires_two_factor' => false]);

    return userWithRole(DefaultRole::Owner);
}

/** The id in the page a save leads to, such as 12 in "/quotes/12/edit". */
function idOfPage(array $answer): int
{
    return (int) explode('/', $answer['page'])[2];
}

test('a contact is added, found, changed and named in the audit log', function () {
    $owner = userWithRole(DefaultRole::Owner);

    $id = idOfPage(toolData(callTool($owner, 'change-admin', ['action' => 'contacts.store', 'fields' => ['first_name' => 'Dummy', 'last_name' => 'Person', 'email' => 'dummy@example.com']])));
    Contact::factory()->create(['first_name' => 'Somebody']);

    $rows = toolData(callTool($owner, 'read-admin', [
        'action' => 'contacts.index', 'only' => ['rows'],
        'fields' => ['filters' => [['filter' => 'name', 'operator' => 'contains', 'value' => 'Dummy']]],
    ]));

    expect(array_column($rows['rows']['data'], 'id'))->toBe([$id])
        ->and(array_keys($rows))->toBe(['rows']);

    toolData(callTool($owner, 'change-admin', ['action' => 'contacts.update', 'parameters' => ['contact' => $id], 'fields' => ['first_name' => 'Dummy', 'last_name' => 'Changed']]));

    expect(toolData(callTool($owner, 'read-admin', ['action' => 'contacts.show', 'parameters' => ['contact' => $id]])))->toHaveKey('contact.lastName', 'Changed')
        ->and(AuditLog::query()->where('subject_type', Contact::ALIAS)->where('subject_id', $id)->pluck('source')->unique()->all())->toBe([AuditSource::Assistant]);
});

test('a user only reaches the records they can see', function () {
    $user = userWithPermissions(['assistant.connection.use', 'contacts.contact.view.own', 'contacts.contact.update.own', 'contacts.contact.delete.own']);
    $own = Contact::factory()->ownedBy($user)->create();
    $other = Contact::factory()->ownedBy(User::factory()->create())->create(['first_name' => 'Hidden']);
    $about = fn (Contact $contact): array => ['parameters' => ['contact' => $contact->id]];

    expect(array_column(toolData(callTool($user, 'read-admin', ['action' => 'contacts.index']))['rows']['data'], 'id'))->toBe([$own->id])
        ->and(toolData(callTool($user, 'read-admin', ['action' => 'contacts.show', ...$about($own)])))->toHaveKey('contact.id', $own->id)
        ->and(toolError(callTool($user, 'read-admin', ['action' => 'contacts.show', ...$about($other)])))->toContain('Not allowed')
        ->and(toolError(callTool($user, 'change-admin', ['action' => 'contacts.update', 'fields' => ['first_name' => 'X'], ...$about($other)])))->toContain('Not allowed')
        ->and(toolError(callTool($user, 'run-sensitive-admin-action', ['action' => 'contacts.destroy', 'confirmed' => true, ...$about($other)])))->toContain('Not allowed')
        ->and(toolError(callTool($user, 'read-admin', ['action' => 'activities.timeline.index', 'parameters' => ['target' => Contact::ALIAS, 'id' => $other->id]])))->toContain('Not allowed')
        ->and($other->refresh()->first_name)->toBe('Hidden');
});

test('a user is only offered what their role allows', function () {
    $user = userWithPermissions(['assistant.connection.use', 'contacts.contact.view.own', 'pipelines.deal.view.team', 'pipelines.deal.update.own']);

    $actions = collect(toolData(callTool($user, 'list-admin-actions'))['areas'])->flatten(1)->pluck('action');

    expect($actions)->toContain('contacts.index', 'deals.stage', 'activities.timeline.index', 'platform.search')
        ->not->toContain('contacts.store', 'contacts.erase', 'deals.owner', 'invoices.index', 'payments.store', 'communications.emails.store', 'platform.users.index');
});

test('work on a deal runs from enquiry to payment, and customers only hear from it after a yes', function () {
    Storage::fake('local');
    $owner = installForRecords();
    $change = fn (string $action, array $rest = []): array => toolData(callTool($owner, 'change-admin', ['action' => $action, ...$rest]));
    $confirm = fn (string $action, array $rest = []): array => toolData(callTool($owner, 'run-sensitive-admin-action', ['action' => $action, 'confirmed' => true, ...$rest]));

    $deal = idOfPage($confirm('leads.deals.store', ['fields' => ['first_name' => 'Dummy', 'email' => 'dummy@example.com', 'title' => 'Dummy deal', 'value' => '100.00']]));

    $quote = ['parameters' => ['quote' => idOfPage($change('quotes.store', ['parameters' => ['deal' => $deal]]))]];
    $lines = ['lines' => [['description' => 'Dummy work', 'quantity' => '2', 'unit_price' => '50.00']]];
    $change('quotes.update', [...$quote, 'fields' => $lines]);

    expect(toolError(callTool($owner, 'change-admin', ['action' => 'quotes.send', ...$quote])))->toContain('run-sensitive-admin-action')
        ->and(toolError(callTool($owner, 'run-sensitive-admin-action', ['action' => 'quotes.send', 'confirmed' => false, ...$quote])))->toContain('Nothing was done')
        ->and(Quote::query()->sole()->status)->toBe(QuoteStatus::Draft)
        ->and(CustomerMessage::query()->count())->toBe(0);

    $confirm('quotes.send', $quote);

    expect(Quote::query()->sole()->status)->toBe(QuoteStatus::Sent)
        ->and(CustomerMessage::query()->sole()->to_address)->toBe('dummy@example.com');

    $invoice = ['parameters' => ['invoice' => idOfPage($change('invoices.store', ['parameters' => ['deal' => $deal]]))]];
    $confirm('invoices.issue', $invoice);
    $confirm('payments.store', [...$invoice, 'fields' => ['amount' => '100.00', 'method' => 'cash', 'date' => now('Australia/Sydney')->toDateString(), 'send_receipt' => false]]);

    expect(Invoice::query()->sole()->status)->toBe(InvoiceStatus::Paid)
        ->and(Payment::query()->count())->toBe(1)
        ->and(CustomerMessage::query()->count())->toBe(1);
});

test('a job is booked in a free window that was read before', function () {
    $owner = installForRecords();
    $technician = Technician::factory()->create();
    $deal = Deal::factory()->create();
    $about = ['parameters' => ['deal' => $deal->id]];

    $choices = toolData(callTool($owner, 'read-admin', ['action' => 'scheduling.bookings.create', ...$about]))['choices'];
    $free = collect($choices['free'])->firstWhere('technicianId', $technician->user_id);
    $window = collect($choices['days'])->firstWhere('date', $free['date'])['windows'][$free['index']];
    $fields = ['technician_id' => $technician->user_id, 'date' => $free['date'], 'window' => $window['start'], 'windows' => 1, 'address_line1' => '1 Dummy Street'];

    expect(toolError(callTool($owner, 'change-admin', ['action' => 'scheduling.bookings.store', 'fields' => $fields, ...$about])))->toContain('run-sensitive-admin-action')
        ->and(Booking::query()->count())->toBe(0);

    $answer = toolData(callTool($owner, 'run-sensitive-admin-action', ['action' => 'scheduling.bookings.store', 'fields' => $fields, 'confirmed' => true, ...$about]));

    expect(Booking::query()->sole()->deal_id)->toBe($deal->id)
        ->and($answer['page'])->toBe('/scheduling/bookings/'.Booking::query()->sole()->id);
});

test('parts a page loads later are read too', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $deal = Deal::factory()->create();

    expect(toolData(callTool($owner, 'read-admin', ['action' => 'dashboard'])))->toHaveKeys(['hasSections', 'sections'])
        ->and(toolData(callTool($owner, 'read-admin', ['action' => 'deals.show', 'parameters' => ['deal' => $deal->id]])))->not->toHaveKey('assignment')
        ->and(array_column(toolData(callTool($owner, 'read-admin', ['action' => 'deals.show', 'parameters' => ['deal' => $deal->id], 'only' => ['assignment']]))['assignment']['owners'], 'id'))->toContain($owner->id)
        ->and(toolError(callTool($owner, 'read-admin', ['action' => 'deals.show', 'parameters' => ['deal' => $deal->id], 'only' => ['nothing']])))->toContain('no such parts');
});

test('a number in the filters of a page works as in its address', function () {
    $owner = userWithRole(DefaultRole::Owner);
    toolData(callTool($owner, 'change-admin', ['action' => 'platform.saved_views.store', 'parameters' => ['list' => 'contacts.contacts'], 'fields' => ['name' => 'Dummy view', 'visibility' => 'personal', 'sort' => 'email']]));
    $view = SavedView::query()->sole();

    expect(toolData(callTool($owner, 'read-admin', ['action' => 'contacts.index', 'fields' => ['view' => $view->id]])))->toHaveKey('activeView', $view->id);
});

test('a page that leads elsewhere says where', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $survivor = Contact::factory()->create();
    $merged = Contact::factory()->mergedInto($survivor)->create();

    expect(toolData(callTool($owner, 'read-admin', ['action' => 'contacts.show', 'parameters' => ['contact' => $merged->id]])))->toHaveKey('page', "/contacts/{$survivor->id}");
});

test('a csv file is uploaded for an import with the other values of the form', function () {
    Storage::fake('local');
    $owner = userWithRole(DefaultRole::Owner);

    $answer = toolData(callTool($owner, 'upload-to-admin', [
        'action' => 'platform.imports.store', 'file_name' => 'dummy.csv', 'fields' => ['importer' => 'contacts.contacts'],
        'content' => base64_encode("First name,Email\nDummy,dummy@example.com\n"),
    ]));

    expect($answer['page'])->toBe('/imports/'.ImportRun::query()->sole()->id)
        ->and(Contact::query()->count())->toBe(0);
});

test('a company gets its vehicles, terms and people, and its deal says which vehicle', function () {
    $owner = installForRecords();
    $contact = Contact::factory()->create();
    $deal = Deal::factory()->for($contact)->create();
    $change = fn (string $action, array $parameters, array $fields): array => toolData(callTool($owner, 'change-admin', ['action' => $action, 'parameters' => $parameters, 'fields' => $fields]));

    $company = idOfPage($change('companies.store', [], ['name' => 'Dummy Fleet']));
    $about = ['company' => $company];
    toolData(callTool($owner, 'run-sensitive-admin-action', ['action' => 'companies.terms', 'confirmed' => true, 'parameters' => $about, 'fields' => ['payment_due_days' => 30, 'credit_limit' => '5000.00', 'is_on_hold' => false]]));
    $change('companies.contacts.store', $about, ['contact_id' => $contact->id]);
    $change('companies.assets.store', $about, ['identifier' => 'ABC123', 'custom_fields' => ['make' => 'Toyota']]);

    $page = toolData(callTool($owner, 'read-admin', ['action' => 'companies.show', 'parameters' => $about]));

    expect($page)->toHaveKey('company.terms.creditLimit', '5000.0000')
        ->toHaveKey('contacts.total', 1)
        ->toHaveKey('assetLabels.plural', 'Vehicles')
        ->toHaveKey('assets.0.identifier', 'ABC123')
        ->toHaveKey('assets.0.customFields.make', 'Toyota');

    $change('deals.assets', ['deal' => $deal->id], ['asset_ids' => [$page['assets'][0]['id']]]);

    expect($deal->assets()->sole()->identifier)->toBe('ABC123');
});
