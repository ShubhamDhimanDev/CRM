<?php

use App\Models\User;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Platform\Enums\ActorType;
use App\Modules\Platform\Models\AuditLog;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

use function Pest\Laravel\actingAs;

/**
 * A test-only audited model on a test-only table.
 *
 * @property int $id
 * @property string $name
 * @property string $status
 */
class AuditedServiceJob extends Model
{
    use RecordsAudit, SoftDeletes;

    protected $table = 'audited_service_jobs';

    protected $guarded = [];

    protected $hidden = ['access_code'];

    /**
     * @return list<string>
     */
    public function auditRedact(): array
    {
        return ['internal_ref'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bank_reference' => 'encrypted',
            'amount' => 'integer',
            'settings' => AsArrayObject::class,
        ];
    }
}

/**
 * A test-only audited model whose label candidates are all hidden by the redaction rule but one.
 */
class AuditedPrivateNote extends Model
{
    use RecordsAudit;

    protected $table = 'audited_private_notes';

    protected $guarded = [];

    protected $hidden = ['name'];

    /**
     * @return list<string>
     */
    public function auditRedact(): array
    {
        return ['email'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['title' => 'encrypted'];
    }
}

beforeEach(function () {
    Schema::create('audited_service_jobs', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('status');
        $table->integer('amount')->nullable();
        $table->string('access_code')->nullable();
        $table->text('bank_reference')->nullable();
        $table->string('webhook_token')->nullable();
        $table->string('internal_ref')->nullable();
        $table->text('settings')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('audited_private_notes', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->text('title');
        $table->string('email');
        $table->string('number');
        $table->timestamps();
    });

    $this->previousMorphMap = Relation::morphMap();
    Relation::morphMap([
        'testing.service_job' => AuditedServiceJob::class,
        'testing.private_note' => AuditedPrivateNote::class,
    ]);
});

afterEach(function () {
    Relation::morphMap($this->previousMorphMap, false);
});

it('records the attributes of a created record', function () {
    $user = User::factory()->create(['name' => 'Asha Patel', 'email' => 'asha@example.test']);

    actingAs($user);
    $job = AuditedServiceJob::query()->create(['name' => 'Boiler service', 'status' => 'open', 'amount' => 120]);

    $entry = AuditLog::query()->sole();
    expect($entry->event)->toBe('testing.service_job.created')
        ->and($entry->subject_type)->toBe('testing.service_job')
        ->and($entry->subject_id)->toBe($job->id)
        ->and($entry->subject_label)->toBe('Boiler service')
        ->and($entry->actor_type)->toBe(ActorType::User)
        ->and($entry->actor_id)->toBe($user->id)
        ->and($entry->actor_label)->toBe('Asha Patel <asha@example.test>')
        ->and($entry->diff)->toBe([
            'before' => [],
            'after' => ['name' => 'Boiler service', 'status' => 'open', 'amount' => 120],
        ]);
});

it('records only the changed attributes of an update', function () {
    $job = AuditedServiceJob::query()->create(['name' => 'Boiler service', 'status' => 'open', 'amount' => 120]);

    $job->update(['status' => 'won', 'amount' => 120]);

    $entry = AuditLog::query()->where('event', 'testing.service_job.updated')->sole();
    expect($entry->diff)->toBe([
        'before' => ['status' => 'open'],
        'after' => ['status' => 'won'],
    ]);
});

it('records nothing when an update changes only timestamps', function () {
    $job = AuditedServiceJob::query()->create(['name' => 'Boiler service', 'status' => 'open']);

    $this->travel(1)->minutes();
    $job->touch();

    expect(AuditLog::query()->pluck('event')->all())->toBe(['testing.service_job.created']);
});

it('stores a secret attribute as redacted while showing that it changed', function (string $attribute) {
    $job = AuditedServiceJob::query()->create(['name' => 'Boiler service', 'status' => 'open', $attribute => 'first-secret-value']);

    $job->update([$attribute => 'second-secret-value']);

    $created = AuditLog::query()->where('event', 'testing.service_job.created')->sole();
    $updated = AuditLog::query()->where('event', 'testing.service_job.updated')->sole();
    expect($created->diff['after'][$attribute])->toBe(RecordAudit::REDACTED)
        ->and($updated->diff)->toBe([
            'before' => [$attribute => RecordAudit::REDACTED],
            'after' => [$attribute => RecordAudit::REDACTED],
        ])
        ->and(AuditLog::query()->where('diff', 'like', '%secret-value%')->exists())->toBeFalse();
})->with([
    'hidden attribute' => 'access_code',
    'encrypted cast' => 'bank_reference',
    'secret-looking name' => 'webhook_token',
    'name listed by auditRedact()' => 'internal_ref',
]);

it('redacts secret keys inside an array-object attribute', function () {
    AuditedServiceJob::query()->create([
        'name' => 'Boiler service',
        'status' => 'open',
        'settings' => ['api_key' => 'sk-live-123', 'region' => 'eu'],
    ]);

    $entry = AuditLog::query()->sole();
    expect($entry->diff['after']['settings'])->toBe(['api_key' => RecordAudit::REDACTED, 'region' => 'eu'])
        ->and(AuditLog::query()->where('diff', 'like', '%sk-live-123%')->exists())->toBeFalse();
});

it('does not use a hidden, encrypted or model-redacted attribute as the label', function () {
    AuditedPrivateNote::query()->create([
        'name' => 'Hidden name',
        'title' => 'Encrypted title',
        'email' => 'private@example.test',
        'number' => 'PN-0042',
    ]);

    expect(AuditLog::query()->sole()->subject_label)->toBe('PN-0042');
});

it('records a soft delete and a restore without a diff and without an extra update entry', function () {
    $job = AuditedServiceJob::query()->create(['name' => 'Boiler service', 'status' => 'open']);

    $job->delete();
    $job->restore();

    $entries = AuditLog::query()->orderBy('id')->get();
    expect($entries->pluck('event')->all())->toBe([
        'testing.service_job.created',
        'testing.service_job.deleted',
        'testing.service_job.restored',
    ])
        ->and($entries[1]->diff)->toBeNull()
        ->and($entries[2]->diff)->toBeNull();
});

it('records the attributes a record had when it is permanently deleted', function () {
    $job = AuditedServiceJob::query()->create(['name' => 'Boiler service', 'status' => 'open', 'amount' => 120]);

    $job->forceDelete();

    $entry = AuditLog::query()->where('event', 'testing.service_job.deleted')->sole();
    expect($entry->diff)->toBe([
        'before' => ['name' => 'Boiler service', 'status' => 'open', 'amount' => 120],
        'after' => [],
    ]);
});

it('rolls the audit entry back with the change when the transaction fails', function () {
    $createAndFail = fn () => DB::transaction(function () {
        AuditedServiceJob::query()->create(['name' => 'Boiler service', 'status' => 'open']);

        throw new RuntimeException('The booking calendar is unavailable.');
    });

    expect($createAndFail)->toThrow(RuntimeException::class)
        ->and(AuditedServiceJob::query()->exists())->toBeFalse()
        ->and(AuditLog::query()->exists())->toBeFalse();
});
