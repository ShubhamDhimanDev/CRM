<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Activities\Actions\AddNote;
use App\Modules\Activities\Actions\CreateTask;
use App\Modules\Activities\Actions\LogCall;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Activities\Data\TaskData;
use App\Modules\Activities\Enums\CallDirection;
use App\Modules\Activities\Enums\CallOutcome;
use App\Modules\Activities\Events\ActivityLogged;
use App\Modules\Billing\Actions\CreateInvoiceForDeal;
use App\Modules\Billing\Actions\IssueInvoice;
use App\Modules\Billing\Actions\MarkInvoiceOverdue;
use App\Modules\Billing\Actions\SendInvoice;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalogue\Actions\CreateItem;
use App\Modules\Catalogue\Data\DocumentLineContent;
use App\Modules\Catalogue\Data\ItemData;
use App\Modules\Catalogue\Enums\ItemType;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Contacts\Data\ContactData;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Leads\Actions\CaptureLead;
use App\Modules\Leads\Actions\ScoreLeads;
use App\Modules\Leads\Data\AttributionData;
use App\Modules\Leads\Data\LeadData;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Payments\Actions\RecordManualPayment;
use App\Modules\Payments\Data\PaymentEntry;
use App\Modules\Pipelines\Actions\MarkDealLost;
use App\Modules\Pipelines\Actions\MarkDealWon;
use App\Modules\Pipelines\Actions\MoveDealToStage;
use App\Modules\Pipelines\Enums\DealPriority;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\LostReason;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\CustomField;
use App\Modules\Platform\Models\Team;
use App\Modules\Quotes\Actions\AcceptQuote;
use App\Modules\Quotes\Actions\CreateQuote;
use App\Modules\Quotes\Actions\SaveQuote;
use App\Modules\Quotes\Actions\SendQuote;
use App\Modules\Quotes\Data\QuoteAcceptance;
use App\Modules\Quotes\Data\QuoteContent;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Scheduling\Actions\AddTechnician;
use App\Modules\Scheduling\Actions\CompleteJob;
use App\Modules\Scheduling\Actions\CreateBooking;
use App\Modules\Scheduling\Data\BookingSlot;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Queries\FreeWindows;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A small, realistic set of made-up records to try the CRM with: two months
 * of leads for a tyre and vehicle service, with quotes, jobs, invoices and
 * payments. `php artisan db:seed --class=DemoDataSeeder` after `crm:install`;
 * it needs no development packages.
 *
 * It uses the Actions of the modules and moves the clock, so totals, numbers,
 * PDFs and timelines are real. Nothing leaves the CRM: emails end in memory,
 * and the events that start automation rules, reminders and notifications are
 * not sent. Every address is at example.com. Refused in production and in a
 * database that already has contacts. Demo data of an earlier run, also one
 * that was stopped halfway, is deleted first; `RemoveDemoDataSeeder` only
 * deletes it.
 */
class DemoDataSeeder extends Seeder
{
    /** The payload of every demo lead, by which `RemoveDemoDataSeeder` finds them. */
    public const array MARK = ['demo' => true];

    public const string TEAM = 'Demo team';

    private const int LEADS = 60;

    private const int DAYS = 60;

    private const array FIRST_NAMES = ['Priya', 'Liam', 'Mei', 'Jack', 'Aisha', 'Noah', 'Chloe', 'Omar', 'Grace', 'Ethan', 'Sofia', 'Ravi'];

    private const array LAST_NAMES = ['Nair', 'Walker', 'Chen', 'Murphy', 'Khan', 'Taylor', 'Martin', 'Haddad', 'Wilson', 'Nguyen'];

    private const array PLACES = [['Parramatta', '2150'], ['Bondi', '2026'], ['Chatswood', '2067'], ['Penrith', '2750'], ['Liverpool', '2170'], ['Manly', '2095']];

    private const array VEHICLES = [['Toyota', 'Corolla', '205/55R16'], ['Mazda', 'CX-5', '225/65R17'], ['Hyundai', 'i30', '205/55R16'], ['Ford', 'Ranger', '265/65R17'], ['Kia', 'Sportage', '225/60R17']];

    /** Name, SKU, type, price, cost. */
    public const array ITEMS = [
        ['Touring tyre 205/55R16', 'DEMO-TYR-16', ItemType::Product, '149.00', '92.00'],
        ['SUV tyre 225/65R17', 'DEMO-TYR-17', ItemType::Product, '215.00', '140.00'],
        ['All-terrain tyre 265/65R17', 'DEMO-TYR-AT', ItemType::Product, '289.00', '198.00'],
        ['Car battery 60Ah', 'DEMO-BAT-60', ItemType::Product, '239.00', '150.00'],
        ['Mobile fitting and balancing', 'DEMO-FIT', ItemType::Service, '35.00', '12.00'],
        ['Puncture repair', 'DEMO-PUN', ItemType::Service, '45.00', '10.00'],
        ['Wheel alignment', 'DEMO-ALI', ItemType::Service, '89.00', '30.00'],
        ['Call-out fee', 'DEMO-CALL', ItemType::Service, '49.00', '15.00'],
    ];

    /** Name, address, role. */
    private const array STAFF = [
        ['Maya Manager', 'demo.manager@example.com', DefaultRole::Manager],
        ['Adam Agent', 'demo.agent@example.com', DefaultRole::Agent],
        ['Ella Agent', 'demo.agent2@example.com', DefaultRole::Agent],
        ['Tom Technician', 'demo.technician@example.com', DefaultRole::FieldTechnician],
        ['Tara Technician', 'demo.technician2@example.com', DefaultRole::FieldTechnician],
    ];

    private CarbonImmutable $now;

    private string $timezone;

    /**
     * What still has to happen, by moment. Later steps are added by earlier ones.
     *
     * @var array<string, Closure(): void>
     */
    private array $agenda = [];

    private int $steps = 0;

    /** @var list<User> */
    private array $sales = [];

    /** @var list<CatalogueItem> */
    private array $items = [];

    /** @var list<Pipeline> */
    private array $pipelines = [];

    /** @var list<LeadSource> */
    private array $sources = [];

    /** @var list<string> */
    private array $dealFields = [];

    public function run(Settings $settings): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data does not belong in production.');
        }

        // A run that was stopped halfway leaves records behind.
        if (array_sum((new RemoveDemoDataSeeder)->found()) > 0) {
            $this->command->warn('There is demo data already. It has to go first.');
            $this->call(RemoveDemoDataSeeder::class);

            if (array_sum((new RemoveDemoDataSeeder)->found()) > 0) {
                throw new RuntimeException('There is still demo data. Nothing was added.');
            }
        }

        if (Contact::query()->withTrashed()->exists()) {
            throw new RuntimeException('This database already has contacts. Demo data only goes into a fresh install.');
        }

        $regional = $settings->get(RegionalSettings::class);

        if ($regional->currency === null) {
            throw new RuntimeException('Run `php artisan crm:install` first.');
        }

        $this->timezone = $regional->timezone;
        $this->now = CarbonImmutable::now('UTC');
        $password = $this->command->secret('Password for the demo staff logins (at least 12 characters, empty: nobody can sign in as them)');

        if (is_string($password) && $password !== '' && mb_strlen($password) < 12) {
            throw new RuntimeException('The password needs at least 12 characters. Nothing was changed.');
        }

        $this->command->info('Adding demo data. This can take a minute; let it finish.');

        $this->quietly(function () use ($password): void {
            // The same data every time.
            mt_srand(7);
            Date::setTestNow($this->now->subDays(self::DAYS + 1));

            $this->staff(is_string($password) && $password !== '' ? $password : Str::password(40));
            $this->catalogue();
            $this->pipelines = array_values(Pipeline::query()->whereNull('archived_at')->orderBy('position')->get()->all());
            $this->sources = array_values(LeadSource::query()->whereIn('key', ['manual', 'website'])->get()->all());
            $this->dealFields = array_values(CustomField::query()->where('entity', Deal::ALIAS)->pluck('key')->all());

            foreach (range(1, self::LEADS) as $number) {
                $daysAgo = (self::LEADS - $number) * self::DAYS / self::LEADS;
                $this->at($this->now->subMinutes((int) ($daysAgo * 1440) + mt_rand(5, 600)), fn () => $this->lead($number));
            }

            while ($this->agenda !== []) {
                ksort($this->agenda);
                $moment = (string) array_key_first($this->agenda);
                $step = $this->agenda[$moment];
                unset($this->agenda[$moment]);
                Date::setTestNow(CarbonImmutable::createFromTimestampUTC((int) $moment));
                $step();
            }
        });

        // The events that score a lead were kept quiet above.
        app(ScoreLeads::class)->handle(Deal::query()->where('status', DealStatus::Open)->get());

        $this->command->info(sprintf(
            'Added %d contacts, %d deals, %d quotes, %d jobs and %d invoices.',
            Contact::query()->count(), Deal::query()->count(), Quote::query()->count(), Booking::query()->count(), Invoice::query()->count(),
        ));
    }

    /**
     * @return list<string>
     */
    public static function staffEmails(): array
    {
        return array_column(self::STAFF, 1);
    }

    /**
     * Runs the callback without anything leaving the CRM, also when a queue
     * worker is running, and puts the clock back.
     */
    private function quietly(Closure $callback): void
    {
        $queue = config('queue.default');
        $mailer = config('mail.default');
        $events = Event::getFacadeRoot();

        config(['queue.default' => 'sync', 'mail.default' => 'array']);
        Queue::setDefaultDriver('sync');
        Mail::setDefaultDriver('array');
        // Only the last-contact times of the deals follow from an event that is kept.
        Event::fake([fn (string $event): bool => str_starts_with($event, 'App\\Modules\\') && $event !== ActivityLogged::class]);

        try {
            $callback();
        } finally {
            Date::setTestNow();
            Event::swap($events);
            config(['queue.default' => $queue, 'mail.default' => $mailer]);
            Queue::setDefaultDriver($queue);
            Mail::setDefaultDriver($mailer);
        }
    }

    /**
     * Plans a step. What would be in the future does not happen.
     *
     * @param  Closure(): mixed  $step
     */
    private function at(CarbonImmutable $moment, Closure $step): void
    {
        if ($moment->lessThanOrEqualTo($this->now)) {
            $this->agenda[sprintf('%011d.%06d', $moment->getTimestamp(), ++$this->steps)] = function () use ($step): void {
                $step();
            };
        }
    }

    private function later(int $fromMinutes, int $toMinutes, Closure $step): void
    {
        $this->at(CarbonImmutable::now('UTC')->addMinutes(mt_rand($fromMinutes, $toMinutes)), $step);
    }

    private function staff(string $password): void
    {
        $team = Team::query()->create(['name' => self::TEAM, 'type' => 'team']);
        $hash = Hash::make($password);

        foreach (self::STAFF as [$name, $email, $role]) {
            $user = User::query()->forceCreate([
                'name' => $name,
                'email' => $email,
                'password' => $hash,
                'email_verified_at' => now(),
                'primary_team_id' => $team->id,
            ]);
            $user->assignRole($role->value);
            $team->members()->attach($user->id, ['is_manager' => $role === DefaultRole::Manager]);
            $this->withoutEmails($user);

            if ($role === DefaultRole::FieldTechnician) {
                app(AddTechnician::class)->handle($user->id, $name === 'Tom Technician' ? '#2563eb' : '#16a34a');
            } else {
                $this->sales[] = $user;
            }
        }
    }

    /**
     * Their addresses do not exist, so the daily emails would only bounce.
     */
    private function withoutEmails(User $user): void
    {
        foreach (app(NotificationTypeRegistry::class)->all() as $type) {
            if ($type->isConfigurable(NotificationChannel::Mail)) {
                NotificationPreference::query()->create(['user_id' => $user->id, 'type' => $type->key, 'channel' => NotificationChannel::Mail, 'enabled' => false]);
            }
        }
    }

    private function catalogue(): void
    {
        foreach (self::ITEMS as [$name, $sku, $type, $price, $cost]) {
            $this->items[] = app(CreateItem::class)->handle(null, new ItemData(type: $type, name: $name, sellPrice: $price, sku: $sku, includesCost: true, costPrice: $cost));
        }
    }

    private function lead(int $number): void
    {
        $owner = $this->pick($this->sales);
        $first = self::FIRST_NAMES[$number % count(self::FIRST_NAMES)];
        $last = self::LAST_NAMES[intdiv($number, 2) % count(self::LAST_NAMES)];
        [$locality, $postcode] = $this->pick(self::PLACES);
        [$make, $model, $size] = $this->pick(self::VEHICLES);
        $source = $this->pick($this->sources);

        $submission = new LeadSubmission(['source_id' => $source->id, 'status' => SubmissionStatus::Pending, 'payload' => self::MARK, 'received_at' => now()]);
        $deal = app(CaptureLead::class)->handle($submission, new LeadData(
            contact: new ContactData(
                firstName: $first,
                lastName: $last,
                email: Str::lower("{$first}.{$last}.{$number}@example.com"),
                // Numbers set aside for fiction in Australia.
                phone: sprintf('0491 570 %03d', $number),
                addressLine1: mt_rand(1, 200).' Example Street',
                locality: $locality,
                postcode: $postcode,
            ),
            title: $this->pick(['New tyres', 'Puncture repair', 'Battery replacement', 'Wheel alignment', 'Tyre rotation'])." for {$make} {$model}",
            value: (string) (mt_rand(9, 90) * 10),
            priority: $this->pick([DealPriority::Low, DealPriority::Normal, DealPriority::Normal, DealPriority::High]),
            pipelineId: $this->pipelines[$number % 5 === 0 ? count($this->pipelines) - 1 : 0]->id,
            customFields: array_intersect_key([
                'vehicle_registration' => sprintf('DMO%03d', $number),
                'vehicle_make' => $make,
                'vehicle_model' => $model,
                'tyre_size' => $size,
                'quantity' => mt_rand(1, 4),
            ], array_flip($this->dealFields)),
            message: 'Can you come to my home or office this week?',
            attribution: $source->key === 'website' ? new AttributionData(utmSource: $this->pick(['google', 'facebook', 'newsletter']), utmMedium: 'cpc') : new AttributionData,
            ownerId: $owner->id,
        ), $source->key === 'manual' ? $owner : null)->deal;

        // The last few have not been answered yet.
        if ($number <= self::LEADS - 4) {
            $this->later(10, 300, fn () => $this->firstCall($deal->id, $owner, mt_rand(1, 100)));
        }
    }

    private function firstCall(int $dealId, User $owner, int $luck): void
    {
        $deal = $this->deal($dealId);
        $target = app(TimelineTargetRegistry::class)->forRecord($deal) ?? throw new RuntimeException('Deals have no timeline.');
        $answers = $luck > 10;

        app(LogCall::class)->handle($owner, $target, $deal, CallDirection::Outbound, $answers ? CallOutcome::Connected : CallOutcome::NoAnswer, $answers ? mt_rand(2, 12) : null, $answers ? 'Went through what they need and the prices.' : null);

        $next = $deal->pipeline->stages()->where('type', 'open')->whereNull('archived_at')->orderBy('position')->skip(1)->first();

        if ($next !== null) {
            app(MoveDealToStage::class)->handle($owner, $deal, $next->id);
        }

        app(CreateTask::class)->handle($owner, new TaskData(
            title: $answers ? "Follow up {$deal->contact->display_name}" : "Try {$deal->contact->display_name} again",
            type: 'call',
            ownerId: $owner->id,
            dueAt: CarbonImmutable::now('UTC')->addDays(mt_rand(1, 6)),
            dueHasTime: true,
            contextType: Deal::ALIAS,
            contextId: $deal->id,
        ));

        match (true) {
            $luck <= 20 => $this->later(1440, 8000, fn () => $this->lose($dealId, $owner)),
            $luck <= 30 => null,
            default => $this->later(60, 2000, fn () => $this->quote($dealId, $owner, $luck)),
        };
    }

    private function quote(int $dealId, User $owner, int $luck): void
    {
        $deal = $this->deal($dealId);
        $quote = app(CreateQuote::class)->handle($owner, $deal);
        $lines = [[$this->items[mt_rand(0, 3)], mt_rand(1, 4)], [$this->items[4], 1]];

        if (mt_rand(1, 3) === 1) {
            $lines[] = [$this->items[mt_rand(5, 7)], 1];
        }

        $quote = app(SaveQuote::class)->handle($owner, $quote, new QuoteContent(
            lines: array_map(fn (array $line): DocumentLineContent => new DocumentLineContent(
                description: $line[0]->name,
                quantity: (string) $line[1],
                unitPrice: $line[0]->sell_price->storageValue(),
                itemId: $line[0]->id,
                sku: $line[0]->sku,
            ), $lines),
            title: $deal->title,
        ));

        // Some stay a draft.
        if ($luck <= 35) {
            return;
        }

        app(SendQuote::class)->handle($owner, $quote);

        match (true) {
            $luck <= 45 => null,
            $luck <= 55 => $this->later(2000, 9000, fn () => $this->lose($dealId, $owner)),
            default => $this->later(120, 4000, function () use ($quote, $dealId, $owner, $luck): void {
                app(AcceptQuote::class)->handle($quote->refresh(), new QuoteAcceptance($this->deal($dealId)->contact->display_name, '192.0.2.10', null));
                $this->later(30, 600, fn () => $this->book($dealId, $owner, $luck));
            }),
        };
    }

    private function book(int $dealId, User $owner, int $luck): void
    {
        $deal = $this->deal($dealId);
        $today = CarbonImmutable::now($this->timezone);
        $free = app(FreeWindows::class)->handle($today->addDay()->toDateString(), $today->addDays(8)->toDateString());

        if ($free === []) {
            return;
        }

        $chosen = $this->pick($free);
        $booking = app(CreateBooking::class)->handle($owner, $deal, new BookingSlot($chosen->technicianId, $chosen->window->date, $chosen->window->start));

        $this->at($chosen->window->endsAt, function () use ($booking, $chosen, $dealId, $owner, $luck): void {
            app(CompleteJob::class)->handle(User::query()->findOrFail($chosen->technicianId), $booking->refresh(), 'All done, tyre pressures checked.');
            $this->later(15, 200, fn () => $this->invoice($dealId, $owner, $luck));
        });
    }

    private function invoice(int $dealId, User $owner, int $luck): void
    {
        $deal = $this->deal($dealId);
        $invoice = app(CreateInvoiceForDeal::class)->handle($owner, $deal);

        if ($luck <= 60) {
            return;
        }

        $invoice = app(IssueInvoice::class)->handle($owner, $invoice);
        app(SendInvoice::class)->handle($owner, $invoice);
        app(MarkDealWon::class)->handle($owner, $deal, $invoice->total->storageValue());

        if ($luck <= 70) {
            $this->at(CarbonImmutable::now('UTC')->addDays(16), fn () => app(MarkInvoiceOverdue::class)->handle($invoice->refresh()));

            return;
        }

        $this->later(30, 9000, function () use ($invoice, $owner, $luck): void {
            $due = $invoice->refresh()->balance_due;

            app(RecordManualPayment::class)->handle($owner, $invoice, new PaymentEntry(
                amount: $luck <= 78 ? '50.00' : $due->storageValue(),
                method: $this->pick(['card_terminal', 'bank_transfer', 'cash']),
                date: CarbonImmutable::now($this->timezone)->toDateString(),
            ));
        });
    }

    private function lose(int $dealId, User $owner): void
    {
        $deal = $this->deal($dealId);
        $reason = $this->pick(array_values(LostReason::query()->whereNull('archived_at')->where('requires_note', false)->get()->all()));
        $target = app(TimelineTargetRegistry::class)->forRecord($deal) ?? throw new RuntimeException('Deals have no timeline.');

        app(AddNote::class)->handle($owner, $target, $deal, 'They decided not to go ahead.');
        app(MarkDealLost::class)->handle($owner, $deal, $reason->id);
    }

    private function deal(int $id): Deal
    {
        return Deal::query()->findOrFail($id);
    }

    /**
     * @template TItem
     *
     * @param  non-empty-array<int, TItem>|array<int, TItem>  $items  A list
     * @return TItem
     */
    private function pick(array $items): mixed
    {
        if ($items === []) {
            throw new RuntimeException('The install lacks pipelines, lead sources or lost reasons. Run `php artisan crm:install` first.');
        }

        return $items[mt_rand(0, count($items) - 1)];
    }
}
