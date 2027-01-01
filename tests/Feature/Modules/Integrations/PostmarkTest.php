<?php

use App\Models\User;
use App\Modules\Activities\Models\Activity;
use App\Modules\Communications\Access\MessagesOfErasedContact;
use App\Modules\Communications\Actions\AllowEmailAgain;
use App\Modules\Communications\Actions\RecordEmailBounce;
use App\Modules\Communications\Actions\RecordMessageDelivery;
use App\Modules\Communications\Actions\RecordSpamComplaint;
use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\Data\OutgoingMessage;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Jobs\SendCustomerEmail;
use App\Modules\Communications\Models\BouncedAddress;
use App\Modules\Communications\Models\ConsentRecord;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\EmailCampaign;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Communications\Queries\CampaignAudience;
use App\Modules\Communications\Queries\EmailCampaigns;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Integrations\Adapters\Postmark\PostmarkConnectionChecker;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Enums\WebhookStatus;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Platform\Actions\StoreDocument;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

/*
| Emails through Postmark and its reports about them, with simulated answers
| and reports (TASK-0390). Nothing is sent to Postmark.
*/

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake(StoreDocument::DISK);
    config(['app.url' => 'https://crm.example.com']);
    MoneyFixtures::business();
    MessageTemplate::factory()->create(['key' => 'quote_sent', 'subject' => 'Your quote', 'body' => 'Hello.']);
    $this->owner = staffMember(DefaultRole::Admin);
    $this->quote = MoneyFixtures::quote();
    $this->contact = $this->quote->contact;
    $this->contact->update(['email' => 'Pat@example.com', 'email_normalized' => 'pat@example.com', 'owner_id' => $this->owner->id]);
    $this->quote->deal->update(['owner_id' => $this->owner->id]);
    $this->connection = IntegrationConnection::factory()->forProvider('postmark')
        ->withCredentials(['server_token' => 'token-1', 'webhook_password' => 'a-long-webhook-password'])
        ->create(['settings' => ['from_address' => 'office@acme.example']]);
    $this->answers = fn (array $answer = ['MessageID' => 'pm-1', 'ErrorCode' => 0], int $status = 200) => Http::fake(['api.postmarkapp.com/email' => Http::response($answer, $status)]);
    $this->send = fn (?User $sender = null): CustomerMessage => app(SendCustomerMessage::class)->handle(new OutgoingMessage('quote_sent', $this->quote, $this->contact->refresh(), $this->quote->deal, sender: $sender))->refresh();
    $this->sent = fn (array $values = []): CustomerMessage => CustomerMessage::factory()->sent()->about($this->quote->deal)->create(['contact_id' => $this->contact->id, 'to_address' => 'Pat@example.com', 'subject' => 'Your quote', ...$values]);
});

/**
 * @param  array<string, mixed>  $values
 */
function postmarkReports(string $type, CustomerMessage $message, array $values = [], string $password = 'a-long-webhook-password'): TestResponse
{
    return test()->withHeader('Authorization', 'Basic '.base64_encode("postmark:{$password}"))->postJson('/webhooks/postmark', [
        'RecordType' => $type,
        'MessageID' => 'pm-1',
        'Metadata' => ['reference' => $message->reference()],
        'MessageStream' => 'outbound',
        ...match ($type) {
            'Delivery' => ['Recipient' => 'pat@example.com', 'DeliveredAt' => '2026-12-31T06:00:00Z', 'Details' => '250 OK'],
            'SubscriptionChange' => ['Recipient' => 'pat@example.com', 'ChangedAt' => '2026-12-31T06:00:00Z', 'Origin' => 'Recipient', 'SuppressSending' => true, 'SuppressionReason' => 'ManualSuppression'],
            'SpamComplaint' => ['ID' => 43, 'Type' => 'SpamComplaint', 'Email' => 'pat@example.com', 'Inactive' => true, 'Subject' => 'Your quote'],
            default => ['ID' => 42, 'Type' => 'HardBounce', 'Email' => 'pat@example.com', 'Inactive' => true, 'Subject' => 'Your quote', 'Details' => 'smtp;550 no such user'],
        },
        ...$values,
    ]);
}

describe('sending', function () {
    it('sends an email about an order with a reference and without a tracking link of Postmark', function () {
        ($this->answers)();

        expect(($this->send)())->status->toBe(MessageStatus::Sent)->provider_message_id->toBe('pm-1');

        $id = CustomerMessage::query()->sole()->id;
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('X-Postmark-Server-Token', 'token-1')
            && str_contains($request['From'], '<office@acme.example>')
            && $request['To'] === 'Pat@example.com'
            && $request['Subject'] === 'Your quote'
            && str_contains($request['HtmlBody'], 'Hello.') && str_contains($request['TextBody'], 'Hello.')
            && $request['Metadata'] === ['reference' => "message-{$id}"]
            && $request['MessageStream'] === 'outbound'
            && $request['TrackOpens'] === false);
    });

    it('sends files along', function () {
        ($this->answers)();
        Storage::disk(StoreDocument::DISK)->put('q.pdf', '%PDF-1');
        $message = CustomerMessage::factory()->create(['to_address' => 'pat@example.com', 'html' => '<p>Hi</p>', 'attachments' => [['path' => 'q.pdf', 'name' => 'Quote 1.pdf']]]);

        dispatch_sync(new SendCustomerEmail($message->id));

        Http::assertSent(fn (Request $request): bool => $request['Attachments'][0]['Name'] === 'Quote 1.pdf' && base64_decode($request['Attachments'][0]['Content']) === '%PDF-1');
    });

    it('sends follow-ups in the broadcast stream', function () {
        ($this->answers)();
        $message = CustomerMessage::factory()->create(['to_address' => 'pat@example.com', 'html' => '<p>Hi</p>', 'is_marketing' => true, 'link_token' => str_repeat('a', 40)]);

        dispatch_sync(new SendCustomerEmail($message->id));

        Http::assertSent(fn (Request $request): bool => $request['MessageStream'] === 'broadcast' && ! isset($request['Headers']));
    });

    it('says why Postmark refused an email', function () {
        ($this->answers)(['ErrorCode' => 406, 'Message' => 'Inactive recipient pat@example.com'], 422);

        expect(($this->send)())->status->toBe(MessageStatus::Failed)->error->toStartWith('Postmark sends nothing to this address any more');
    });

    it('uses the mail server while Postmark is not connected', function () {
        $this->connection->update(['status' => ConnectionStatus::Disconnected]);

        expect(($this->send)()->status)->toBe(MessageStatus::Sent);
        Http::assertNothingSent();
    });
});

describe('reports', function () {
    it('refuses a wrong password', function () {
        $message = ($this->sent)();

        postmarkReports('Bounce', $message, password: 'another')->assertUnauthorized();

        expect($message->refresh()->status)->toBe(MessageStatus::Sent);
    });

    it('notes once that an email arrived', function () {
        $message = ($this->sent)();

        postmarkReports('Delivery', $message)->assertOk();
        postmarkReports('Delivery', $message)->assertOk();

        expect($message->refresh())->status->toBe(MessageStatus::Sent)->delivered_at->not->toBeNull()
            ->and(Activity::query()->where('type', RecordMessageDelivery::EMAIL_DELIVERED)->sole()->summary)->toBe('Email delivered: Your quote');
    });

    it('notes a bounce, even after the email arrived, tells the owner and writes there no more', function () {
        $message = ($this->sent)(['delivered_at' => now()]);

        postmarkReports('Bounce', $message)->assertOk();
        postmarkReports('Bounce', $message, ['ID' => 44])->assertOk();

        expect($message->refresh())->status->toBe(MessageStatus::Failed)->bounced_at->not->toBeNull()->delivered_at->toBeNull()
            ->error->toBe('The mailbox does not exist or takes no email.')
            ->and(Activity::query()->where('type', SendCustomerMessage::EMAIL_NOT_SENT)->count())->toBe(1)
            ->and(alertedUsers(RecordEmailBounce::NOTIFICATION))->toBe([$this->owner->id])
            ->and(BouncedAddress::query()->sole()->email)->toBe('pat@example.com')
            ->and(($this->send)())->status->toBe(MessageStatus::Skipped)->error->toBe('Emails to this address came back. Check the address on the contact page.');

        // A corrected address works at once.
        ($this->answers)();
        $this->contact->update(['email' => 'pat@new.example', 'email_normalized' => 'pat@new.example']);
        expect(($this->send)()->status)->toBe(MessageStatus::Sent);
    });

    it('tells who sent the email before the owner of the deal', function () {
        $sender = staffMember(DefaultRole::Admin);

        postmarkReports('Bounce', ($this->sent)(['sent_by' => $sender->id]))->assertOk();

        expect(alertedUsers(RecordEmailBounce::NOTIFICATION))->toBe([$sender->id]);
    });

    it('goes on writing to a full mailbox', function () {
        $message = ($this->sent)();

        postmarkReports('Bounce', $message, ['Type' => 'SoftBounce', 'Inactive' => false])->assertOk();

        expect($message->refresh())->status->toBe(MessageStatus::Failed)->error->toBe('The mailbox is full or out of order.')
            ->and(BouncedAddress::query()->count())->toBe(0);
    });

    it('stores nothing for reports it has no use for', function (string $type, array $values) {
        $message = ($this->sent)();

        postmarkReports($type, $message, $values)->assertOk();

        expect(WebhookCall::query()->count())->toBe(0)->and($message->refresh()->status)->toBe(MessageStatus::Sent);
    })->with([
        'an email that is still tried' => ['Bounce', ['Type' => 'Transient', 'Inactive' => false]],
        'an automatic reply' => ['Bounce', ['Type' => 'AutoResponder', 'Inactive' => false]],
        'a bounce reported twice' => ['SubscriptionChange', ['SuppressionReason' => 'HardBounce']],
        'a change by the business' => ['SubscriptionChange', ['Origin' => 'Customer']],
        'an email of another program' => ['Delivery', ['Metadata' => []]],
    ]);

    it('ignores the report of another install with the same number', function () {
        $message = ($this->sent)();

        postmarkReports('Bounce', $message, ['Email' => 'someone@else.example'])->assertOk();

        expect(WebhookCall::query()->sole()->status)->toBe(WebhookStatus::Ignored)->and($message->refresh()->status)->toBe(MessageStatus::Sent);
    });

    it('stops the follow-ups when the customer unsubscribes at Postmark or reports spam', function (string $type) {
        $message = ($this->sent)(['is_marketing' => true]);

        postmarkReports($type, $message)->assertOk();

        expect(app(MarketingConsent::class)->allows($this->contact->refresh()))->toBeFalse()
            ->and($message->refresh()->status)->toBe(MessageStatus::Sent)
            ->and(Activity::query()->where('type', RecordSpamComplaint::COMPLAINED)->count())->toBe($type === 'SpamComplaint' ? 1 : 0);
    })->with(['SubscriptionChange', 'SpamComplaint']);

    it('counts the emails of a campaign without alerts or timeline entries for each', function () {
        $campaign = EmailCampaign::factory()->create();
        $about = ['about_type' => EmailCampaign::ALIAS, 'about_id' => $campaign->id];

        postmarkReports('Delivery', ($this->sent)($about))->assertOk();
        postmarkReports('Bounce', ($this->sent)($about))->assertOk();

        expect(app(EmailCampaigns::class)->detail($campaign)['results'])->toMatchArray(['delivered' => 1, 'bounced' => 1, 'failed' => 1, 'sent' => 1])
            ->and(alertedUsers(RecordEmailBounce::NOTIFICATION))->toBe([])
            ->and(Activity::query()->where('type', RecordMessageDelivery::EMAIL_DELIVERED)->exists())->toBeFalse();
    });
});

it('leaves bounced addresses out of a campaign and says how many', function () {
    foreach (['ada@example.com', 'bob@example.com'] as $email) {
        $contact = Contact::factory()->create(['email' => $email, 'email_normalized' => $email]);
        ConsentRecord::factory()->create(['contact_id' => $contact->id, 'email' => $email]);
    }
    BouncedAddress::factory()->create(['email' => 'bob@example.com']);
    $audience = app(CampaignAudience::class);
    $state = $audience->resolve($this->owner, []);

    expect($audience->counts($this->owner, $state))->toMatchArray(['recipients' => 1, 'bounced' => 1, 'sameAddress' => 0]);
});

it('forgets the address when the contact is erased', function () {
    postmarkReports('Bounce', ($this->sent)())->assertOk();

    app(MessagesOfErasedContact::class)->erase($this->contact->refresh());

    expect(BouncedAddress::query()->count())->toBe(0);
});

describe('allowing an address again', function () {
    beforeEach(function () {
        BouncedAddress::factory()->create(['email' => 'pat@example.com', 'reason' => 'The mailbox does not exist or takes no email.']);
        $this->allow = fn (User $user) => $this->actingAs($user)->delete(route('communications.contacts.bounced-email.destroy', $this->contact));
    });

    it('shows the bounce on the contact page and opens the address here and at Postmark', function () {
        Http::fake(['api.postmarkapp.com/message-streams/*' => Http::response(['Suppressions' => [['EmailAddress' => 'pat@example.com', 'Status' => 'Deleted', 'Message' => null]]])]);
        $panels = $this->actingAs($this->owner)->get(route('contacts.show', $this->contact))->assertOk()->inertiaProps('panels');
        expect(collect($panels)->firstWhere('key', 'communications.bounced_email')['props'])->toMatchArray(['email' => 'pat@example.com', 'canChange' => true]);

        ($this->allow)($this->owner)->assertSessionHasNoErrors()->assertRedirect(route('contacts.show', $this->contact));

        expect(BouncedAddress::query()->count())->toBe(0)
            ->and(Activity::query()->where('type', AllowEmailAgain::ALLOWED)->count())->toBe(1);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/message-streams/outbound/suppressions/delete') && $request['Suppressions'] === [['EmailAddress' => 'pat@example.com']]);
    });

    it('keeps the address closed when Postmark does', function () {
        Http::fake(['api.postmarkapp.com/message-streams/*' => Http::response(['Suppressions' => [['EmailAddress' => 'pat@example.com', 'Status' => 'Failed', 'Message' => 'No']]])]);

        ($this->allow)($this->owner)->assertSessionHasErrors('email');

        expect(BouncedAddress::query()->count())->toBe(1);
    });

    it('is only for those who may change the contact', function () {
        ($this->allow)(User::factory()->create())->assertForbidden();

        expect(BouncedAddress::query()->count())->toBe(1);
    });
});

it('checks the token, the password and the streams', function (array $settings, string $password, array $answer, int $status, ?string $error) {
    Http::fake(['api.postmarkapp.com/message-streams' => Http::response($answer, $status)]);
    $connection = IntegrationConnection::factory()->forProvider('postmark')->withCredentials(['server_token' => 'token-1', 'webhook_password' => $password])
        ->make(['settings' => ['from_address' => 'office@acme.example', ...$settings]]);

    expect(app(PostmarkConnectionChecker::class)->check($connection)->message)->toBe($error);
})->with(function () {
    $streams = ['MessageStreams' => [['ID' => 'outbound', 'MessageStreamType' => 'Transactional'], ['ID' => 'broadcast', 'MessageStreamType' => 'Broadcasts']]];
    $password = 'a-long-webhook-password';

    return [
        'good' => [[], $password, $streams, 200, null],
        'no address' => [['from_address' => 'office'], $password, $streams, 200, 'The sender address is not an email address.'],
        'short password' => [[], 'short', $streams, 200, 'The webhook password needs at least 20 characters.'],
        'wrong token' => [[], $password, ['ErrorCode' => 10], 401, 'Postmark does not accept the server API token.'],
        'unknown stream' => [['marketing_stream' => 'news'], $password, $streams, 200, 'The server in Postmark has no broadcast stream with the ID "news".'],
    ];
});
