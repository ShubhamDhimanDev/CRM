<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\LostReason;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Team;
use App\Modules\Scheduling\Models\Technician;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Two years of made-up records of a busy install (scale level S1, ADR-0004),
 * to try the pages and their speed (TASK-0142):
 * `php artisan db:seed --class=ExampleDataSeeder` after `crm:install`.
 *
 * It writes the rows directly, so no message is sent, no rule runs and the
 * audit log stays empty. Refused in production and in a database that
 * already has contacts.
 */
class ExampleDataSeeder extends Seeder
{
    public const int DEALS = 50_000;

    private const int CONTACTS = 40_000;

    private const int CHUNK = 500;

    private const int DAYS = 730;

    private const array FIRST_NAMES = ['Alex', 'Billie', 'Charlie', 'Dana', 'Eden', 'Frankie', 'Gray', 'Harper', 'Indy', 'Jules', 'Kit', 'Logan', 'Morgan', 'Noel', 'Quinn', 'Riley'];

    private const array LAST_NAMES = ['Abbott', 'Baker', 'Carter', 'Dawson', 'Ellis', 'Foster', 'Grant', 'Hughes', 'Irwin', 'Jensen', 'Keller', 'Lawson', 'Mercer', 'Nolan', 'Osborne', 'Porter'];

    private const array LOCALITIES = [['Northgate', '1001'], ['Easton', '1002'], ['Southbank', '1003'], ['Westfield', '1004'], ['Riverside', '1005']];

    private CarbonImmutable $now;

    private string $currency;

    /**
     * Rows waiting to be written, by table.
     *
     * @var array<string, list<array<string, mixed>>>
     */
    private array $rows = [];

    public function run(Settings $settings): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Example data does not belong in production.');
        }

        if (Contact::query()->exists()) {
            throw new RuntimeException('This database already has contacts. Example data only goes into a fresh install.');
        }

        $this->now = CarbonImmutable::now('UTC');
        $this->currency = $settings->get(RegionalSettings::class)->currency
            ?? throw new RuntimeException('Run `php artisan crm:install` first.');

        // The same data every time.
        mt_srand(1);

        DB::transaction(function (): void {
            $users = $this->users();
            $this->contacts($users);
            $this->deals($users, $this->technicians());

            foreach (array_keys($this->rows) as $table) {
                $this->flush($table);
            }
        });
    }

    /**
     * Two teams, each with a manager and three agents.
     *
     * @return list<array{id: int, team: int}>
     */
    private function users(): array
    {
        $users = [];

        foreach (['North', 'South'] as $name) {
            $team = Team::factory()->create(['name' => $name]);

            foreach ([DefaultRole::Manager, DefaultRole::Agent, DefaultRole::Agent, DefaultRole::Agent] as $number => $role) {
                $user = User::factory()->create([
                    'name' => "{$name} {$role->value} ".($number + 1),
                    'email' => Str::lower("{$name}.{$role->value}.".($number + 1)).'@example.com',
                    'primary_team_id' => $team->id,
                ]);
                $user->assignRole($role->value);
                DB::table('team_user')->insert(['team_id' => $team->id, 'user_id' => $user->id, 'is_manager' => $role === DefaultRole::Manager, 'created_at' => $this->now, 'updated_at' => $this->now]);
                $users[] = ['id' => $user->id, 'team' => $team->id];
            }
        }

        return $users;
    }

    /**
     * @return list<int>
     */
    private function technicians(): array
    {
        $ids = [];

        foreach (range(1, 4) as $number) {
            $user = User::factory()->create(['name' => "Technician {$number}", 'email' => "technician.{$number}@example.com"]);
            $user->assignRole(DefaultRole::FieldTechnician->value);
            $ids[] = Technician::factory()->create(['user_id' => $user->id, 'position' => $number])->id;
        }

        return $ids;
    }

    /**
     * @param  list<array{id: int, team: int}>  $users
     */
    private function contacts(array $users): void
    {
        for ($id = 1; $id <= self::CONTACTS; $id++) {
            $first = $this->pick(self::FIRST_NAMES);
            $last = $this->pick(self::LAST_NAMES);
            [$locality, $postcode] = $this->pick(self::LOCALITIES);
            $user = $this->pick($users);
            $email = Str::lower("{$first}.{$last}.{$id}@example.com");
            $created = $this->now->subMinutes(mt_rand(0, self::DAYS * 1440));

            $this->add('contacts', [
                'id' => $id,
                'first_name' => $first,
                'last_name' => $last,
                'display_name' => "{$first} {$last}",
                'email' => $email,
                'email_normalized' => $email,
                'phone' => sprintf('555 01%05d', $id),
                'address_line1' => mt_rand(1, 200).' Example Street',
                'locality' => $locality,
                'postcode' => $postcode,
                'owner_id' => $user['id'],
                'team_id' => $user['team'],
                'created_at' => $created,
                'updated_at' => $created,
            ]);
        }
    }

    /**
     * @param  list<array{id: int, team: int}>  $users
     * @param  list<int>  $technicians
     */
    private function deals(array $users, array $technicians): void
    {
        $pipeline = Pipeline::query()->where('is_default', true)->sole();
        $stages = $pipeline->stages()->orderBy('position')->get();
        $open = $stages->where('type.value', 'open')->pluck('id')->values()->all();
        $won = $stages->where('type.value', 'won')->pluck('id')->sole();
        $lost = $stages->where('type.value', 'lost')->pluck('id')->sole();
        $sources = LeadSource::query()->pluck('id')->all();
        $reasons = LostReason::query()->pluck('id')->all();

        for ($id = 1; $id <= self::DEALS; $id++) {
            $created = $this->now->subMinutes(mt_rand(0, self::DAYS * 1440));
            $isRecent = $created->greaterThan($this->now->subDays(45));
            $status = $isRecent && mt_rand(1, 100) <= 80 ? 'open' : $this->pick(['won', 'won', 'lost', 'lost', 'lost', 'open']);
            $status = $status === 'open' && ! $isRecent && mt_rand(1, 100) <= 80 ? 'lost' : $status;
            $contacted = mt_rand(1, 100) <= 90 ? $this->notInFuture($created->addMinutes(mt_rand(2, 2000))) : null;
            $closed = $status === 'open' ? null : $this->notInFuture($created->addMinutes(mt_rand(2000, 30000)));
            $user = $this->pick($users);
            $owner = ['owner_id' => $user['id'], 'team_id' => $user['team']];
            $contactId = mt_rand(1, self::CONTACTS);
            $value = mt_rand(80, 2500);
            $deal = ['deal_id' => $id, 'contact_id' => $contactId];
            $times = ['created_at' => $created, 'updated_at' => $closed ?? $created];

            $this->add('deals', [
                'id' => $id,
                'title' => $this->pick(['Tyre replacement', 'Wheel alignment', 'Puncture repair', 'Battery change', 'Yearly service'])." {$id}",
                'contact_id' => $contactId,
                'pipeline_id' => $pipeline->id,
                'stage_id' => match ($status) {
                    'won' => $won, 'lost' => $lost, default => $this->pick($open)
                },
                'status' => $status,
                'value' => $value,
                'priority' => $this->pick(['low', 'normal', 'normal', 'normal', 'high']),
                ...$owner,
                'stage_entered_at' => $closed ?? $created,
                'first_contacted_at' => $contacted,
                'last_activity_at' => $closed ?? $contacted ?? $created,
                'won_at' => $status === 'won' ? $closed : null,
                'lost_at' => $status === 'lost' ? $closed : null,
                'closed_at' => $closed,
                'lost_reason_id' => $status === 'lost' && $reasons !== [] ? $this->pick($reasons) : null,
                ...$times,
            ]);
            $this->add('lead_attributions', ['deal_id' => $id, 'source_id' => $this->pick($sources), 'channel' => $this->pick(['paid_search', 'organic_search', 'direct', 'referral', 'other']), 'postcode' => $this->pick(self::LOCALITIES)[1], 'captured_at' => $created]);
            $this->add('deal_stage_changes', ['deal_id' => $id, 'from_stage_id' => null, 'to_stage_id' => $open[0], 'changed_at' => $created]);

            foreach (range(1, mt_rand(2, 8)) as $number) {
                $isCall = $number % 2 === 0;
                $at = $this->notInFuture($created->addMinutes($number * mt_rand(30, 3000)));
                $this->add('activities', [
                    'type' => $isCall ? 'activities.call' : 'activities.note',
                    'subject_type' => Deal::ALIAS, 'subject_id' => $id,
                    'context_type' => Deal::ALIAS, 'context_id' => $id,
                    'contact_id' => $contactId, 'actor_id' => $user['id'],
                    'occurred_at' => $at,
                    'summary' => $isCall ? 'Call' : 'Note',
                    'body' => 'Asked about the price and a time next week. Prefers the morning.',
                    'properties' => $isCall ? '{"direction":"outbound","outcome":"answered","duration_seconds":120}' : null,
                    'counts_as_contact' => $isCall,
                    'created_at' => $at, 'updated_at' => $at,
                ]);
            }

            $isDone = $closed !== null || mt_rand(1, 100) <= 40;
            $due = $created->addDays(mt_rand(1, 40));
            $this->add('tasks', [
                'title' => 'Call the customer back', 'type' => 'call', 'due_at' => $due, 'due_has_time' => true,
                'status' => $isDone ? 'completed' : 'open', ...$owner,
                'context_type' => Deal::ALIAS, 'context_id' => $id, 'contact_id' => $contactId,
                'completed_at' => $isDone ? $this->notInFuture($due) : null, 'completed_by' => $isDone ? $user['id'] : null,
                ...$times,
            ]);

            if ($status !== 'won' && mt_rand(1, 100) > 50) {
                continue;
            }

            $money = ['currency' => $this->currency, 'prices_include_tax' => true, 'tax_rounding' => 'per_document', 'subtotal' => $value, 'discount_total' => 0, 'net_total' => $value, 'tax_total' => 0, 'total' => $value];
            $line = ['position' => 0, 'description' => 'Work and parts', 'quantity' => 1, 'unit_price' => $value, 'tax_rate_key' => 'exempt', 'tax_name' => 'Exempt', 'tax_percent' => 0, 'subtotal' => $value, 'discount' => 0, 'document_discount_share' => 0, 'net' => $value, 'tax' => 0, 'total' => $value, ...$times];
            $sent = $this->notInFuture($created->addDay());

            $this->add('quotes', [
                'id' => $id, 'number' => sprintf('EX-Q-%06d', $id), ...$deal, ...$owner, ...$money,
                'status' => $status === 'won' ? 'accepted' : 'sent', 'title' => 'Quote',
                'issue_date' => $sent->toDateString(), 'valid_until' => $sent->addDays(30)->toDateString(), 'sent_at' => $sent,
                'accepted_at' => $status === 'won' ? $closed : null, ...$times,
            ]);
            $this->add('quote_lines', ['quote_id' => $id, ...$line]);

            if ($status !== 'won') {
                continue;
            }

            $isPaid = mt_rand(1, 100) <= 85;
            $this->add('invoices', [
                'id' => $id, 'number' => sprintf('EX-INV-%06d', $id), 'quote_id' => $id, ...$deal, ...$owner, ...$money,
                'status' => $isPaid ? 'paid' : 'sent', 'title' => 'Invoice',
                'amount_paid' => $isPaid ? $value : 0, 'balance_due' => $isPaid ? 0 : $value,
                'issue_date' => $closed->toDateString(), 'due_date' => $closed->addDays(14)->toDateString(),
                'issued_at' => $closed, 'sent_at' => $closed, 'paid_at' => $isPaid ? $closed : null, ...$times,
            ]);
            $this->add('invoice_lines', ['invoice_id' => $id, ...$line]);

            if ($isPaid) {
                $this->add('payments', ['invoice_id' => $id, 'method' => 'card_terminal', 'amount' => $value, 'currency' => $this->currency, 'status' => 'succeeded', 'paid_at' => $closed, 'recorded_by' => $user['id'], ...$times]);
            }

            $starts = $closed->addDays(mt_rand(1, 10))->setTime(mt_rand(0, 6), 0);
            $this->add('bookings', [
                ...$deal, ...$owner, 'technician_id' => $this->pick($technicians),
                'status' => $starts->isPast() ? 'completed' : 'scheduled',
                'starts_at' => $starts, 'ends_at' => $starts->addHours(2), 'local_date' => $starts->toDateString(),
                'completed_at' => $starts->isPast() ? $starts->addHours(2) : null, 'reschedule_count' => 0, ...$times,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function add(string $table, array $row): void
    {
        $this->rows[$table][] = $row;

        if (count($this->rows[$table]) >= self::CHUNK) {
            // What other rows point at goes first.
            foreach (['contacts', 'deals', 'quotes', 'invoices'] as $parent) {
                $this->flush($parent);
            }

            $this->flush($table);
        }
    }

    private function flush(string $table): void
    {
        $rows = $this->rows[$table] ?? [];
        $this->rows[$table] = [];

        if ($rows !== []) {
            DB::table($table)->insert($rows);
        }
    }

    private function notInFuture(CarbonImmutable $time): CarbonImmutable
    {
        return $time->min($this->now);
    }

    /**
     * @template TItem
     *
     * @param  array<int, TItem>  $items  A list
     * @return TItem
     */
    private function pick(array $items): mixed
    {
        if ($items === []) {
            throw new RuntimeException('The install lacks users, lead sources or technicians. Run `php artisan crm:install` first.');
        }

        return $items[mt_rand(0, count($items) - 1)];
    }
}
