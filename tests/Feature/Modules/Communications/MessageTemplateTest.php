<?php

use App\Modules\Billing\Models\Invoice;
use App\Modules\Communications\Actions\SaveMessageTemplate;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Quotes\Models\Quote;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    MoneyFixtures::business();
    $this->address = ['template' => 'quote_sent', 'channel' => 'email'];
});

it('saves a text and keeps who changed it', function () {
    $user = userWithPermissions([SaveMessageTemplate::PERMISSION]);

    $this->actingAs($user)->put(route('communications.templates.update', $this->address), ['subject' => 'Quote {{quote.number}}', 'body' => "Hello {{contact.first_name | \"there\"}}\r\nTotal {{ quote.total }}"])->assertSessionHasNoErrors();

    expect(MessageTemplate::query()->sole())
        ->key->toBe('quote_sent')
        ->subject->toBe('Quote {{quote.number}}')
        ->body->toBe("Hello {{contact.first_name | \"there\"}}\nTotal {{ quote.total }}")
        ->is_active->toBeTrue()
        ->updated_by->toBe($user->id)
        ->and(AuditLog::query()->where('actor_id', $user->id)->count())->toBe(1);
});

it('refuses a text that could not be sent', function (string $subject, string $body, string $field) {
    $this->actingAs(userWithPermissions([SaveMessageTemplate::PERMISSION]));

    $this->put(route('communications.templates.update', $this->address), ['subject' => $subject, 'body' => $body])->assertSessionHasErrors($field);

    expect(MessageTemplate::query()->count())->toBe(0);
})->with([
    'no subject' => [' ', 'Hello', 'subject'],
    'subject on two lines' => ["Hello\nBcc: other@example.com", 'Hello', 'subject'],
    'no text' => ['Hello', ' ', 'body'],
    'unknown field' => ['Hello', '{{quote.margin}}', 'body'],
    'field of another record' => ['Hello', '{{invoice.total}}', 'body'],
    'broken tag' => ['Hello', 'Dear {{contact.first_name', 'body'],
    'link to something that is no address' => ['Hello', '[Open]({{quote.total}})', 'body'],
    'too long' => ['Hello', str_repeat('a', 10_001), 'body'],
]);

it('switches a message off and on', function () {
    $this->actingAs(userWithPermissions([SaveMessageTemplate::PERMISSION]));
    $text = MessageTemplate::factory()->create(['key' => 'quote_sent']);

    $this->put(route('communications.templates.active', $this->address), ['active' => false])->assertSessionHasNoErrors();
    expect($text->refresh()->is_active)->toBeFalse();

    // Saving a text does not switch it on by itself.
    $this->put(route('communications.templates.update', $this->address), ['subject' => 'New', 'body' => 'New'])->assertSessionHasNoErrors();
    expect($text->refresh())->is_active->toBeFalse()->subject->toBe('New');

    $this->put(route('communications.templates.active', $this->address), ['active' => true]);
    expect($text->refresh()->is_active)->toBeTrue();
});

it('is only for who may edit templates', function (DefaultRole $role, int $status) {
    MessageTemplate::factory()->create(['key' => 'quote_sent']);
    $this->actingAs(MoneyFixtures::user($role));

    $this->get(route('communications.templates.index'))->assertStatus($status);
    $this->get(route('communications.templates.edit', $this->address))->assertStatus($status);
    $this->post(route('communications.templates.preview', $this->address), ['subject' => 'Hi', 'body' => 'Hi'])->assertStatus($status);
    $this->put(route('communications.templates.update', $this->address), ['subject' => 'Hi', 'body' => 'Hi'])->assertStatus($status === 200 ? 302 : 403);
    $this->put(route('communications.templates.active', $this->address), ['active' => false])->assertStatus($status === 200 ? 302 : 403);
})->with([
    'admin' => [DefaultRole::Admin, 200],
    'manager' => [DefaultRole::Manager, 403],
    'accounts' => [DefaultRole::Accounts, 403],
    'agent' => [DefaultRole::Agent, 403],
]);

it('previews with a record only when the user may see that record', function () {
    $user = userWithPermissions([SaveMessageTemplate::PERMISSION, Quote::VIEW_PERMISSION.'.own']);
    $quotes = MoneyFixtures::spread($user, fn ($deal): Quote => MoneyFixtures::quote($deal));
    $preview = fn (?int $record) => $this->actingAs($user)->postJson(route('communications.templates.preview', $this->address), ['subject' => 'Quote {{quote.number}}', 'body' => 'Hello', 'record' => $record]);

    $preview($quotes['own']->id)->assertOk()->assertJsonPath('subject', "Quote {$quotes['own']->number}");
    $preview($quotes['other']->id)->assertForbidden()->assertDontSee($quotes['other']->number);
    $preview(999_999)->assertJsonValidationErrorFor('record');
    $preview(null)->assertOk();
});

it('offers for a preview only records the user may see', function () {
    $user = userWithPermissions([SaveMessageTemplate::PERMISSION, Invoice::VIEW_PERMISSION.'.team']);
    $invoices = MoneyFixtures::spread($user, fn ($deal): Invoice => MoneyFixtures::issuedInvoice($deal));

    $records = $this->actingAs($user)->get(route('communications.templates.edit', ['template' => 'invoice_sent', 'channel' => 'email']))->assertOk()->inertiaProps('records');

    expect(array_column($records, 'value'))->toEqualCanonicalizing([(string) $invoices['own']->id, (string) $invoices['team']->id]);
});

it('answers 404 for a message that does not exist', function (string $template, string $channel) {
    $this->actingAs(userWithPermissions([SaveMessageTemplate::PERMISSION]))->get("/admin/communications/templates/{$template}/{$channel}")->assertNotFound();
})->with(['template' => ['no_such_message', 'email'], 'channel' => ['quote_sent', 'letter']]);
