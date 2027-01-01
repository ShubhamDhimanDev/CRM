<?php

use App\Modules\Billing\Data\Settings\InvoicingSettings;
use App\Modules\Payments\Data\Settings\CardReaderSettings;
use App\Modules\Payments\Data\Settings\OnlinePaymentSettings;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\DocumentSettings;
use App\Modules\Platform\Data\Settings\ModuleSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Quotes\Data\Settings\QuoteDefaultsSettings;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

/*
 * The settings pages of quotes, invoices, online payments and documents
 * (TASK-0113). Taxes, payment terms and numbering have tests of their own.
 */
beforeEach(function () {
    MoneyFixtures::business();
    $this->actingAs(MoneyFixtures::user(DefaultRole::Admin));
});

dataset('commerce settings pages', [
    'quotes' => ['quotes/settings/defaults', QuoteDefaultsSettings::class, ['valid_days' => 10, 'intro' => 'Hello', 'terms' => null]],
    'invoices' => ['billing/settings/invoicing', InvoicingSettings::class, ['trigger' => 'manual', 'auto_mode' => 'issue_and_send']],
    'online payments' => ['payments/settings/online', OnlinePaymentSettings::class, ['allow_partial' => false, 'minimum_partial_amount' => '25.50']],
    'card readers' => ['payments/settings/card-readers', CardReaderSettings::class, ['readers' => [['id' => 'tmr_1', 'name' => 'Front desk']]]],
    'documents' => ['platform/settings/documents', DocumentSettings::class, ['paper_size' => 'letter', 'footer_text' => 'ABN 12 345']],
]);

it('shows the values and saves the changed ones', function (string $page, string $group, array $values) {
    $defaults = $group::defaults();

    expect($this->get("admin/{$page}")->assertOk()->inertiaProps('values'))->toEqual($defaults);
    $this->from("admin/{$page}")->put("admin/{$page}", $values)->assertSessionHasNoErrors()->assertRedirect("admin/{$page}");

    expect($this->get("admin/{$page}")->inertiaProps('values'))->toEqual($values)
        ->and(app(Settings::class)->get($group)->toArray())->toEqual($values)
        ->and(AuditLog::query()->where('event', UpdateSettings::AUDIT_EVENT)->count())->toBe(1);
})->with('commerce settings pages');

it('is open to the roles that look after the money', function (string $page, string $group, array $values) {
    $mayEditDocuments = $group !== DocumentSettings::class;

    foreach ([
        [DefaultRole::Owner, true],
        [DefaultRole::Accounts, $mayEditDocuments],
        [DefaultRole::Manager, false],
        [DefaultRole::Agent, false],
        [DefaultRole::FieldTechnician, false],
    ] as [$role, $isAllowed]) {
        $this->actingAs(MoneyFixtures::user($role));
        $this->get("admin/{$page}")->assertStatus($isAllowed ? 200 : 403);
        $this->put("admin/{$page}", $values)->assertStatus($isAllowed ? 302 : 403);
        expect(app(Settings::class)->get($group)->toArray())->toEqual($isAllowed ? $values : $group::defaults());
        app(UpdateSettings::class)->handle(null, $group, $group::defaults());
    }
})->with('commerce settings pages');

it('refuses a value that cannot be right', function (string $page, string $group, array $values, string $field) {
    $this->put("admin/{$page}", [...$group::defaults(), ...$values])->assertSessionHasErrors($field);

    expect(app(Settings::class)->get($group)->toArray())->toEqual($group::defaults());
})->with([
    'quote valid for no days' => ['quotes/settings/defaults', QuoteDefaultsSettings::class, ['valid_days' => 0], 'valid_days'],
    'quote valid for over a year' => ['quotes/settings/defaults', QuoteDefaultsSettings::class, ['valid_days' => 366], 'valid_days'],
    'quote valid for part of a day' => ['quotes/settings/defaults', QuoteDefaultsSettings::class, ['valid_days' => '1.5'], 'valid_days'],
    'introduction too long' => ['quotes/settings/defaults', QuoteDefaultsSettings::class, ['intro' => str_repeat('a', 5001)], 'intro'],
    'terms too long' => ['quotes/settings/defaults', QuoteDefaultsSettings::class, ['terms' => str_repeat('a', 5001)], 'terms'],
    'unknown moment for an invoice' => ['billing/settings/invoicing', InvoicingSettings::class, ['trigger' => 'full_moon'], 'trigger'],
    'unknown thing to do with it' => ['billing/settings/invoicing', InvoicingSettings::class, ['auto_mode' => null], 'auto_mode'],
    'least amount below zero' => ['payments/settings/online', OnlinePaymentSettings::class, ['minimum_partial_amount' => '-1'], 'minimum_partial_amount'],
    'least amount with a currency' => ['payments/settings/online', OnlinePaymentSettings::class, ['minimum_partial_amount' => '$5'], 'minimum_partial_amount'],
    'card reader without a name' => ['payments/settings/card-readers', CardReaderSettings::class, ['readers' => [['id' => 'tmr_1', 'name' => '']]], 'readers.0.name'],
    'card reader chosen twice' => ['payments/settings/card-readers', CardReaderSettings::class, ['readers' => [['id' => 'tmr_1', 'name' => 'A'], ['id' => 'tmr_1', 'name' => 'B']]], 'readers.0.id'],
    'card reader with a path as its id' => ['payments/settings/card-readers', CardReaderSettings::class, ['readers' => [['id' => '../refunds', 'name' => 'A']]], 'readers.0.id'],
    'unknown paper size' => ['platform/settings/documents', DocumentSettings::class, ['paper_size' => 'a5'], 'paper_size'],
    'footer that does not fit' => ['platform/settings/documents', DocumentSettings::class, ['footer_text' => str_repeat('a', 301)], 'footer_text'],
]);

it('goes away with its module', function (string $page, array $modules) {
    app(UpdateSettings::class)->handle(null, ModuleSettings::class, ['states' => array_fill_keys($modules, false)]);

    $this->get("admin/{$page}")->assertNotFound();
    $this->put("admin/{$page}", [])->assertNotFound();
})->with([
    'quotes' => ['quotes/settings/defaults', ['quotes', 'billing', 'payments', 'accounting']],
    'invoices' => ['billing/settings/invoicing', ['billing', 'payments', 'accounting']],
    'online payments' => ['payments/settings/online', ['payments', 'accounting']],
    'card readers' => ['payments/settings/card-readers', ['payments', 'accounting']],
]);

it('offers an invoice after a job only while there are jobs', function () {
    $offered = fn (): array => array_column($this->get('admin/billing/settings/invoicing')->inertiaProps('triggers'), 'value');
    expect($offered())->toContain('job_completed');

    app(UpdateSettings::class)->handle(null, ModuleSettings::class, ['states' => ['scheduling' => false]]);
    expect($offered())->not->toContain('job_completed');

    // A stored choice stays on the page, else it would show another one.
    app(UpdateSettings::class)->handle(null, InvoicingSettings::class, ['trigger' => 'job_completed', 'auto_mode' => 'draft']);
    expect($offered())->toContain('job_completed');
});

it('makes a sample PDF with the saved settings', function () {
    expect($this->get(route('platform.documents.sample'))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent())->toStartWith('%PDF-');

    $this->actingAs(MoneyFixtures::user(DefaultRole::Accounts))->get(route('platform.documents.sample'))->assertForbidden();
});
