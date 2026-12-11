<?php

use App\Models\User;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Enums\ActorType;
use App\Modules\Platform\Enums\AuditSource;
use App\Modules\Platform\Models\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Casts\ArrayObject as EloquentArrayObject;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

use function Pest\Laravel\actingAs;

class RecordExportFinishedAudit implements ShouldQueue
{
    use Queueable;

    public function handle(RecordAudit $recordAudit): void
    {
        $recordAudit->handle(new AuditEntry('platform.export.finished', context: ['rows' => 42]));
    }
}

beforeEach(function () {
    $this->previousMorphMap = Relation::morphMap();
    Relation::morphMap(['testing.user' => User::class]);
});

afterEach(function () {
    Relation::morphMap($this->previousMorphMap, false);
});

it('records a business event with its actor, subject, diff, context and time', function () {
    $admin = User::factory()->create(['name' => 'Asha Patel', 'email' => 'asha@example.test']);
    $member = User::factory()->create();
    $this->travelTo('2026-12-11 10:15:30.123');

    actingAs($admin);
    $entry = app(RecordAudit::class)->handle(new AuditEntry(
        event: 'platform.role.permissions_changed',
        subject: $member,
        subjectLabel: 'Sales agent',
        before: ['permissions' => ['pipelines.deal.view']],
        after: ['permissions' => ['pipelines.deal.view', 'pipelines.deal.update']],
        context: ['reason' => 'Quarterly review'],
    ));

    $stored = $entry->fresh();
    expect($stored->event)->toBe('platform.role.permissions_changed')
        ->and($stored->actor_type)->toBe(ActorType::User)
        ->and($stored->actor_id)->toBe($admin->id)
        ->and($stored->actor_label)->toBe('Asha Patel <asha@example.test>')
        ->and($stored->subject_type)->toBe('testing.user')
        ->and($stored->subject_id)->toBe($member->id)
        ->and($stored->subject_label)->toBe('Sales agent')
        ->and($stored->diff)->toBe([
            'before' => ['permissions' => ['pipelines.deal.view']],
            'after' => ['permissions' => ['pipelines.deal.view', 'pipelines.deal.update']],
        ])
        ->and($stored->context)->toBe(['reason' => 'Quarterly review'])
        ->and($stored->source)->toBe(AuditSource::Console)
        ->and($stored->occurred_at->format('Y-m-d H:i:s.v'))->toBe('2026-12-11 10:15:30.123');
});

it('redacts secret-looking keys and cuts long values in diffs and context', function () {
    $longNote = str_repeat('a', 1005);

    $entry = app(RecordAudit::class)->handle(new AuditEntry(
        event: 'integrations.connection.updated',
        before: ['settings' => ['API_KEY' => 'sk_old', 'region' => 'eu']],
        after: ['settings' => ['API_KEY' => 'sk_new', 'region' => 'us'], 'note' => $longNote],
        context: ['client_secret' => 'shh', 'rows' => 3],
    ));

    expect($entry->fresh()->diff)->toBe([
        'before' => ['settings' => ['API_KEY' => '[redacted]', 'region' => 'eu']],
        'after' => ['settings' => ['API_KEY' => '[redacted]', 'region' => 'us'], 'note' => str_repeat('a', 1000).'…'],
    ])
        ->and($entry->fresh()->context)->toBe(['client_secret' => '[redacted]', 'rows' => 3]);
});

it('redacts secret keys inside objects passed as values', function (Closure $makeValue) {
    $entry = app(RecordAudit::class)->handle(new AuditEntry(
        event: 'integrations.connection.updated',
        after: ['settings' => $makeValue()],
        context: ['payload' => $makeValue()],
    ));

    $stored = $entry->fresh();
    expect($stored->diff['after']['settings'])->toBe(['api_token' => '[redacted]', 'region' => 'eu'])
        ->and($stored->context['payload'])->toBe(['api_token' => '[redacted]', 'region' => 'eu'])
        ->and(AuditLog::query()->where('diff', 'like', '%tok-123%')->orWhere('context', 'like', '%tok-123%')->exists())->toBeFalse();
})->with([
    'a collection' => fn () => collect(['api_token' => 'tok-123', 'region' => 'eu']),
    'an Eloquent array object' => fn () => new EloquentArrayObject(['api_token' => 'tok-123', 'region' => 'eu']),
    'a plain array object' => fn () => new ArrayObject(['api_token' => 'tok-123', 'region' => 'eu']),
    'an Arrayable' => fn () => new class implements Arrayable
    {
        /**
         * @return array<string, string>
         */
        public function toArray(): array
        {
            return ['api_token' => 'tok-123', 'region' => 'eu'];
        }
    },
    'a JsonSerializable' => fn () => new class implements JsonSerializable
    {
        /**
         * @return array<string, string>
         */
        public function jsonSerialize(): array
        {
            return ['api_token' => 'tok-123', 'region' => 'eu'];
        }
    },
]);

it('stores a model passed as a value with its own redactions and without decrypting it', function () {
    $job = new class extends Model
    {
        protected $hidden = ['access_code'];

        /**
         * @return array<string, string>
         */
        protected function casts(): array
        {
            return ['bank_reference' => 'encrypted'];
        }
    };
    $job->forceFill(['name' => 'Boiler service', 'access_code' => '4321', 'bank_reference' => 'GB29NWBK60161331926819', 'webhook_token' => 'tok-123']);

    $entry = app(RecordAudit::class)->handle(new AuditEntry('pipelines.deal.won', context: ['job' => $job]));

    expect($entry->fresh()->context)->toBe(['job' => [
        'name' => 'Boiler service',
        'access_code' => '[redacted]',
        'bank_reference' => '[redacted]',
        'webhook_token' => '[redacted]',
    ]])
        ->and(AuditLog::query()->where('context', 'like', '%GB29NWBK%')->exists())->toBeFalse();
});

it('applies each model\'s own redactions to lists of models', function (Closure $wrap) {
    $job = new class extends Model
    {
        /**
         * @return array<string, string>
         */
        protected function casts(): array
        {
            return ['bank_reference' => 'encrypted'];
        }

        /**
         * @return list<string>
         */
        public function auditRedact(): array
        {
            return ['customer_email'];
        }
    };
    $job->forceFill(['name' => 'Boiler service', 'customer_email' => 'sam@example.test', 'bank_reference' => 'GB29NWBK60161331926819']);

    $entry = app(RecordAudit::class)->handle(new AuditEntry('reporting.export.finished', context: ['jobs' => $wrap($job)]));

    expect($entry->fresh()->context['jobs'])->toBe([[
        'name' => 'Boiler service',
        'customer_email' => '[redacted]',
        'bank_reference' => '[redacted]',
    ]])
        ->and(AuditLog::query()->where('context', 'like', '%GB29NWBK%')->orWhere('context', 'like', '%sam@example%')->exists())->toBeFalse();
})->with([
    'an Eloquent collection' => fn (Model $job) => new EloquentCollection([$job]),
    'a plain collection' => fn (Model $job) => collect([$job]),
    'a length-aware paginator' => fn (Model $job) => new LengthAwarePaginator([$job], 1, 15),
    'a cursor paginator' => fn (Model $job) => new CursorPaginator([$job], 15),
    'a JSON resource of a collection' => fn (Model $job) => JsonResource::collection(collect([$job])),
]);

it('stores dates and enums as JSON values', function () {
    $entry = app(RecordAudit::class)->handle(new AuditEntry(
        event: 'scheduling.booking.moved',
        after: ['starts_at' => CarbonImmutable::parse('2026-12-14 09:30:00', 'UTC'), 'source' => AuditSource::Web],
    ));

    expect($entry->fresh()->diff['after'])->toBe(['starts_at' => '2026-12-14T09:30:00.000000Z', 'source' => 'web']);
});

it('records an integration actor and source given by the caller', function () {
    actingAs(User::factory()->create());

    $entry = app(RecordAudit::class)->handle(new AuditEntry(
        event: 'payments.payment.received',
        actorType: ActorType::Integration,
        actorLabel: 'stripe webhook',
        source: AuditSource::Webhook,
    ));

    expect($entry->fresh())
        ->actor_type->toBe(ActorType::Integration)
        ->actor_id->toBeNull()
        ->actor_label->toBe('stripe webhook')
        ->source->toBe(AuditSource::Webhook);
});

it('records the system as the actor, labelled with the running command, when nobody is signed in', function () {
    event(new CommandStarting('crm:upgrade', new ArrayInput([]), new NullOutput));

    $entry = app(RecordAudit::class)->handle(new AuditEntry('platform.module.enabled'));

    expect($entry->fresh())
        ->actor_type->toBe(ActorType::System)
        ->actor_id->toBeNull()
        ->actor_label->toBe('crm:upgrade')
        ->source->toBe(AuditSource::Console)
        ->request_id->toBeNull();
});

it('cuts actor and subject labels to 255 characters', function () {
    $entry = app(RecordAudit::class)->handle(new AuditEntry(
        event: 'contacts.contact.merged',
        subject: User::factory()->create(),
        subjectLabel: str_repeat('s', 300),
        actorType: ActorType::Customer,
        actorLabel: str_repeat('c', 300),
    ));

    expect($entry->fresh())
        ->subject_label->toBe(str_repeat('s', 255))
        ->actor_label->toBe(str_repeat('c', 255));
});

it('refuses an actor id of a user that does not exist', function () {
    $record = fn () => app(RecordAudit::class)->handle(new AuditEntry('platform.setting.updated', actorId: 999999));

    expect($record)->toThrow(LogicException::class, 'no such user exists')
        ->and(AuditLog::query()->exists())->toBeFalse();
});

it('refuses an event or a morph alias longer than its 100-character column', function (Closure $makeEntry) {
    expect(fn () => app(RecordAudit::class)->handle($makeEntry()))->toThrow(LogicException::class, 'longer than 100 characters')
        ->and(AuditLog::query()->exists())->toBeFalse();
})->with([
    'event' => fn () => new AuditEntry('platform.setting.'.str_repeat('x', 84)),
    'morph alias' => function () {
        Relation::morphMap(['testing.'.str_repeat('x', 93) => User::class], false);

        return new AuditEntry('platform.user.updated', subject: User::factory()->create());
    },
]);

it('refuses a subject without a morph alias', function () {
    Relation::morphMap($this->previousMorphMap, false);
    $user = User::factory()->create();

    $record = fn () => app(RecordAudit::class)->handle(new AuditEntry('platform.user.updated', subject: $user));

    expect($record)->toThrow(LogicException::class, 'has no morph alias')
        ->and(AuditLog::query()->exists())->toBeFalse();
});

it('records the request id, IP address, user agent and source of a web request', function () {
    $user = User::factory()->create();
    Route::middleware('web')->post('/testing/audit', function () {
        app(RecordAudit::class)->handle(new AuditEntry('platform.setting.updated'));

        return response()->noContent();
    });

    actingAs($user)
        ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->withHeader('User-Agent', str_repeat('u', 300))
        ->post('/testing/audit')
        ->assertNoContent();

    expect(AuditLog::query()->sole())
        ->request_id->toBeUuid()
        ->ip_address->toBe('203.0.113.7')
        ->user_agent->toBe(str_repeat('u', 255))
        ->source->toBe(AuditSource::Web)
        ->actor_id->toBe($user->id);
});

it('attributes a queued job to the user and request that dispatched it', function () {
    config(['queue.default' => 'database']);
    $user = User::factory()->create();
    Route::middleware('web')->post('/testing/audit-export', function () {
        app(RecordAudit::class)->handle(new AuditEntry('platform.export.requested'));
        RecordExportFinishedAudit::dispatch();

        return response()->noContent();
    });
    actingAs($user)
        ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->withHeader('User-Agent', 'Mozilla/5.0 (Test)')
        ->post('/testing/audit-export')
        ->assertNoContent();
    $this->app['auth']->forgetGuards();

    $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1])
        ->assertSuccessful();

    $requested = AuditLog::query()->where('event', 'platform.export.requested')->sole();
    $finished = AuditLog::query()->where('event', 'platform.export.finished')->sole();
    expect($finished)
        ->source->toBe(AuditSource::Queue)
        ->actor_type->toBe(ActorType::User)
        ->actor_id->toBe($user->id)
        ->request_id->toBe($requested->request_id)
        ->ip_address->toBe('203.0.113.7')
        ->user_agent->toBe('Mozilla/5.0 (Test)');
});

it('attributes queued work to a user who signs in during the request', function () {
    config(['queue.default' => 'database']);
    $user = User::factory()->create();
    Route::middleware('web')->post('/testing/sign-in-and-export', function () use ($user) {
        Auth::login($user);
        RecordExportFinishedAudit::dispatch();

        return response()->noContent();
    });
    $this->post('/testing/sign-in-and-export')->assertNoContent();
    $this->app['auth']->forgetGuards();
    $this->app['session.store']->flush();

    $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1])
        ->assertSuccessful();

    expect(AuditLog::query()->where('event', 'platform.export.finished')->sole())
        ->actor_type->toBe(ActorType::User)
        ->actor_id->toBe($user->id);
});

it('attributes queued work to the system after the user signs out during the request', function () {
    config(['queue.default' => 'database']);
    Route::middleware('web')->post('/testing/sign-out-and-export', function () {
        Auth::logout();
        RecordExportFinishedAudit::dispatch();

        return response()->noContent();
    });
    actingAs(User::factory()->create())->post('/testing/sign-out-and-export')->assertNoContent();
    $this->app['auth']->forgetGuards();

    $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1])
        ->assertSuccessful();

    expect(AuditLog::query()->where('event', 'platform.export.finished')->sole())
        ->actor_type->toBe(ActorType::System)
        ->actor_id->toBeNull()
        ->actor_label->toBe(RecordExportFinishedAudit::class);
});

it('refuses to change or remove an entry through the application', function (Closure $change) {
    $entry = AuditLog::factory()->create(['event' => 'platform.setting.updated']);

    expect(fn () => $change($entry))->toThrow(LogicException::class, 'append-only');

    expect($entry->fresh()->event)->toBe('platform.setting.updated');
})->with([
    'saving a changed entry' => fn (AuditLog $entry) => $entry->forceFill(['event' => 'platform.setting.deleted'])->save(),
    'updating the model' => fn (AuditLog $entry) => $entry->update(['event' => 'platform.setting.deleted']),
    'updating quietly' => fn (AuditLog $entry) => $entry->updateQuietly(['event' => 'platform.setting.deleted']),
    'deleting the model' => fn (AuditLog $entry) => $entry->delete(),
    'destroying by id' => fn (AuditLog $entry) => AuditLog::destroy($entry->id),
    'a query update' => fn (AuditLog $entry) => AuditLog::query()->whereKey($entry->id)->update(['event' => 'platform.setting.deleted']),
    'a query delete' => fn (AuditLog $entry) => AuditLog::query()->whereKey($entry->id)->delete(),
    'truncating the table' => fn (AuditLog $entry) => AuditLog::query()->truncate(),
    'incrementing a column' => fn (AuditLog $entry) => $entry->increment('subject_id'),
    'a query updateOrInsert' => fn (AuditLog $entry) => AuditLog::query()->updateOrInsert(['id' => $entry->id], ['event' => 'platform.setting.deleted']),
    'a query updateFrom' => fn (AuditLog $entry) => AuditLog::query()->whereKey($entry->id)->updateFrom(['event' => 'platform.setting.deleted']),
    'updateOrCreate' => fn (AuditLog $entry) => AuditLog::query()->updateOrCreate(['id' => $entry->id], ['event' => 'platform.setting.deleted']),
    'incrementOrCreate' => fn (AuditLog $entry) => AuditLog::query()->incrementOrCreate(['id' => $entry->id], 'subject_id'),
]);
