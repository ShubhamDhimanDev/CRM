<?php

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Contacts\Actions\EraseContact;
use App\Modules\Contacts\Actions\MergeContacts;
use App\Modules\Contacts\Data\MergeChoices;
use App\Modules\Contacts\Enums\MergeSide;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Portal\Models\PortalEmailHold;
use App\Modules\Portal\Queries\FindPortalCustomer;
use App\Modules\Quotes\Models\Quote;
use Inertia\Testing\AssertableInertia;

/** A contact of the owner, with an address that is also in the derived column. */
function portalContact(?User $owner, ?string $email): Contact
{
    return Contact::factory()->create(['owner_id' => $owner?->id, 'email' => $email, 'email_normalized' => $email]);
}

function portalOpensFor(string $email): bool
{
    return app(FindPortalCustomer::class)->handle($email) !== null;
}

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['currency' => 'AUD']);
    $this->agent = staffMember(DefaultRole::Agent);
    $this->colleague = staffMember(DefaultRole::Agent);
    $this->owner = staffMember(DefaultRole::Owner);
    $this->contact = portalContact($this->agent, 'ada@example.com');
    $this->invoiceOf = fn (Contact $contact, User $user): Invoice => Invoice::factory()
        ->forDeal(Deal::factory()->for($contact)->create(['owner_id' => $user->id]))
        ->issued()->totalling('100')->create(['owner_id' => $user->id]);
    $this->changeEmail = fn (User $user, string $email) => $this->actingAs($user)
        ->put(route('contacts.update', $this->contact), ['first_name' => 'Ada', 'email' => $email])
        ->assertSessionHasNoErrors()->assertRedirect();
});

test('an address changed by somebody who cannot see an invoice waits for approval', function () {
    ($this->invoiceOf)($this->contact, $this->colleague);

    ($this->changeEmail)($this->agent, 'Agent@example.com');

    expect(portalOpensFor('agent@example.com'))->toBeFalse()
        ->and(portalOpensFor('ada@example.com'))->toBeFalse();
    $this->get(route('contacts.show', $this->contact))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('panels.0.component', 'portal/email-hold')
        ->where('panels.0.props.email', 'agent@example.com')
        ->where('panels.0.props.by', $this->agent->name)
        ->where('panels.0.props.canApprove', false));

    $this->post(route('portal.email.approve', $this->contact), ['email' => 'agent@example.com'])->assertForbidden();
    expect(portalOpensFor('agent@example.com'))->toBeFalse();

    $this->actingAs($this->owner)->post(route('portal.email.approve', $this->contact), ['email' => 'agent@example.com'])
        ->assertRedirect(route('contacts.show', $this->contact));
    expect(portalOpensFor('agent@example.com'))->toBeTrue()
        ->and(AuditLog::query()->whereIn('event', ['portal.email.held', 'portal.email.approved'])->orderBy('id')->pluck('event')->all())
        ->toBe(['portal.email.held', 'portal.email.approved']);
});

test('a hidden quote counts like a hidden invoice', function () {
    Quote::factory()->forDeal(Deal::factory()->for($this->contact)->create(['owner_id' => $this->colleague->id]))->sent()->create(['owner_id' => $this->colleague->id]);

    ($this->changeEmail)($this->agent, 'agent@example.com');

    expect(portalOpensFor('agent@example.com'))->toBeFalse();
});

test('an address changed by somebody who may see everything opens the portal at once', function () {
    ($this->invoiceOf)($this->contact, $this->agent);

    ($this->changeEmail)($this->agent, 'new@example.com');

    expect(portalOpensFor('new@example.com'))->toBeTrue();
});

test('only the last approved address opens the portal again without approval', function () {
    ($this->invoiceOf)($this->contact, $this->colleague);

    ($this->changeEmail)($this->agent, 'first@example.com');
    ($this->changeEmail)($this->agent, 'second@example.com');
    ($this->changeEmail)($this->agent, 'first@example.com');
    expect(portalOpensFor('first@example.com'))->toBeFalse();

    ($this->changeEmail)($this->agent, 'ada@example.com');
    expect(portalOpensFor('ada@example.com'))->toBeTrue()
        ->and(PortalEmailHold::query()->count())->toBe(0);
});

test('an approval is for the address the user saw', function () {
    ($this->invoiceOf)($this->contact, $this->colleague);
    ($this->changeEmail)($this->agent, 'agent@example.com');

    $this->actingAs($this->owner)->post(route('portal.email.approve', $this->contact), ['email' => 'other@example.com'])->assertSessionHasErrors('email');

    expect(portalOpensFor('agent@example.com'))->toBeFalse();
});

test('a change without a user waits for approval', function () {
    ($this->invoiceOf)($this->contact, $this->colleague);

    $this->contact->update(['email' => 'import@example.com', 'email_normalized' => 'import@example.com']);

    expect(portalOpensFor('import@example.com'))->toBeFalse();
});

test('merging does not open the documents of a customer to another address', function () {
    ($this->invoiceOf)($this->contact, $this->colleague);
    $own = portalContact($this->agent, 'agent@example.com');

    $this->actingAs($this->agent);
    app(MergeContacts::class)->handle($this->agent, $own, $this->contact);

    expect(portalOpensFor('agent@example.com'))->toBeFalse();
});

test('merging keeps an address waiting', function () {
    ($this->invoiceOf)($this->contact, $this->colleague);
    ($this->changeEmail)($this->agent, 'agent@example.com');
    $own = portalContact($this->agent, 'other@example.com');

    app(MergeContacts::class)->handle($this->agent, $own, $this->contact, new MergeChoices(['email' => MergeSide::Merged]));

    expect(portalOpensFor('agent@example.com'))->toBeFalse();
});

test('merging two contacts with one address needs no approval', function () {
    ($this->invoiceOf)($this->contact, $this->colleague);
    $twin = portalContact($this->agent, 'ada@example.com');

    app(MergeContacts::class)->handle($this->agent, $twin, $this->contact);

    expect(portalOpensFor('ada@example.com'))->toBeTrue();
});

test('erasing a contact deletes the addresses that were waiting', function () {
    ($this->invoiceOf)($this->contact, $this->colleague);
    ($this->changeEmail)($this->agent, 'agent@example.com');
    Invoice::query()->update(['status' => 'void', 'balance_due' => '0']);
    Deal::query()->update(['status' => 'lost']);

    app(EraseContact::class)->handle($this->owner, $this->contact);

    expect(PortalEmailHold::query()->count())->toBe(0);
});
