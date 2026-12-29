<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Activities\Models\Activity;
use App\Modules\Activities\Models\Task;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Actions\RefreshAuthorization;
use App\Modules\Platform\Actions\StoreDocument;
use App\Modules\Platform\Models\Team;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\BookingPhoto;
use App\Modules\Scheduling\Models\ServiceReminder;
use App\Modules\Scheduling\Models\Technician;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Takes out what `DemoDataSeeder` added, also when that was stopped halfway:
 * `php artisan db:seed --class=RemoveDemoDataSeeder`. It says what it will
 * delete and asks first.
 *
 * Demo deals are found by the mark on their lead submission, the rest by its
 * link to them, the staff and items by their addresses and SKUs. Whatever was
 * added to a demo deal goes with it. A demo contact, item, team or login that
 * another record still uses stays, and a login that stays is switched off.
 */
class RemoveDemoDataSeeder extends Seeder
{
    /**
     * Rows that only belong to a user, and go with a demo login.
     */
    private const array BELONGS_TO_USER = ['team_user', 'notification_preferences', 'technicians', 'technician_blocks', 'push_subscriptions', 'passkeys', 'saved_views'];

    public function run(): void
    {
        $found = $this->found();

        if (array_sum($found) === 0) {
            $this->command->info('There is no demo data.');

            return;
        }

        $this->command->warn('This deletes the demo data for good, with everything that was added to a demo deal since:');

        foreach (array_filter($found) as $name => $count) {
            $this->command->line("  {$name}: {$count}");
        }

        if (! $this->command->confirm('Delete it?')) {
            $this->command->warn('Nothing was deleted.');

            return;
        }

        $kept = $this->remove();

        $this->command->info('The demo data is deleted.');

        foreach ($kept as $record) {
            $this->command->warn("Kept, because another record uses it: {$record}");
        }
    }

    /**
     * How much demo data there is, by name.
     *
     * @phpstan-impure
     *
     * @return array<string, int>
     */
    public function found(): array
    {
        $deals = $this->demoDeals();

        return [
            'deals' => count($deals),
            'contacts' => count($this->demoContacts($deals)),
            'quotes' => DB::table('quotes')->whereIn('deal_id', $deals)->count(),
            'jobs' => DB::table('bookings')->whereIn('deal_id', $deals)->count(),
            'invoices' => DB::table('invoices')->whereIn('deal_id', $deals)->count(),
            'catalogue items' => $this->demoItems()->count(),
            'staff logins' => $this->demoUsers()->count(),
            'teams' => $this->demoTeams()->count(),
        ];
    }

    /**
     * Deletes it in one go: all of it or, when anything fails, nothing.
     *
     * @return list<string> What stays because something else uses it
     */
    private function remove(): array
    {
        $files = [];

        $kept = DB::transaction(function () use (&$files): array {
            $deals = $this->demoDeals();
            $contacts = $this->demoContacts($deals);
            $quotes = $this->ids(DB::table('quotes')->whereIn('deal_id', $deals));
            $invoices = $this->ids(DB::table('invoices')->whereIn('deal_id', $deals));
            $bookings = $this->ids(DB::table('bookings')->whereIn('deal_id', $deals));
            $creditNotes = $this->ids(DB::table('credit_notes')->whereIn('invoice_id', $invoices));
            $payments = $this->ids(DB::table('payments')->whereIn('invoice_id', $invoices));
            $tasks = $this->ids(DB::table('tasks')->where('context_type', Deal::ALIAS)->whereIn('context_id', $deals));
            $messages = $this->ids(DB::table('customer_messages')->where('context_type', Deal::ALIAS)->whereIn('context_id', $deals));

            $files = [
                ...DB::table('quotes')->whereIn('id', $quotes)->whereNotNull('pdf_path')->pluck('pdf_path')->all(),
                ...DB::table('invoices')->whereIn('id', $invoices)->whereNotNull('pdf_path')->pluck('pdf_path')->all(),
                ...DB::table('credit_notes')->whereIn('id', $creditNotes)->whereNotNull('pdf_path')->pluck('pdf_path')->all(),
                ...DB::table('bookings')->whereIn('id', $bookings)->whereNotNull('signature_path')->pluck('signature_path')->all(),
                ...DB::table('booking_photos')->whereIn('booking_id', $bookings)->pluck('path')->all(),
                ...DB::table('booking_photos')->whereIn('booking_id', $bookings)->pluck('thumbnail_path')->all(),
            ];
            $numbered = [
                Quote::NUMBER_SEQUENCE => count($quotes),
                Invoice::NUMBER_SEQUENCE => DB::table('invoices')->whereIn('id', $invoices)->whereNotNull('number')->count(),
                CreditNote::NUMBER_SEQUENCE => count($creditNotes),
            ];

            $this->forget(Payment::ALIAS, $payments);
            $this->forget(PaymentRefund::ALIAS, $this->ids(DB::table('payment_refunds')->whereIn('payment_id', $payments)));
            $this->forget(PaymentCheckout::ALIAS, $this->ids(DB::table('payment_checkouts')->whereIn('invoice_id', $invoices)));
            DB::table('payment_refunds')->whereIn('payment_id', $payments)->delete();
            DB::table('payments')->whereIn('id', $payments)->delete();
            DB::table('payment_checkouts')->whereIn('invoice_id', $invoices)->delete();

            // With their lines.
            $this->delete('credit_notes', CreditNote::ALIAS, $creditNotes);
            $this->delete('invoices', Invoice::ALIAS, $invoices);
            DB::table('quotes')->whereIn('id', $quotes)->update(['revised_from_id' => null]);
            $this->delete('quotes', Quote::ALIAS, $quotes);
            $this->delete('booking_photos', BookingPhoto::ALIAS, $this->ids(DB::table('booking_photos')->whereIn('booking_id', $bookings)));
            $this->delete('service_reminders', ServiceReminder::ALIAS, $this->ids(DB::table('service_reminders')->whereIn('booking_id', $bookings)->orWhereIn('contact_id', $contacts)));
            $this->delete('bookings', Booking::ALIAS, $bookings);
            $this->delete('tasks', Task::ALIAS, $tasks);
            $this->delete('customer_messages', CustomerMessage::ALIAS, $messages);
            $this->delete('activities', Activity::ALIAS, $this->ids(DB::table('activities')->where('context_type', Deal::ALIAS)->whereIn('context_id', $deals)));
            $this->delete('lead_submissions', LeadSubmission::ALIAS, $this->ids(DB::table('lead_submissions')->whereIn('deal_id', $deals)));
            $this->demoLeads()->delete();
            DB::table('email_threads')->where('context_type', Deal::ALIAS)->whereIn('context_id', $deals)->update(['context_type' => null, 'context_id' => null]);
            DB::table('lead_scores')->whereIn('deal_id', $deals)->delete();
            DB::table('lead_attributions')->whereIn('deal_id', $deals)->delete();
            DB::table('deal_stage_changes')->whereIn('deal_id', $deals)->delete();
            $this->delete('deals', Deal::ALIAS, $deals);

            $kept = [
                ...$this->deleteUnused('contacts', Contact::ALIAS, $contacts, 'display_name'),
                ...$this->deleteUnused('catalogue_items', CatalogueItem::ALIAS, $this->ids($this->demoItems()), 'name'),
            ];

            $users = $this->ids($this->demoUsers());
            $teams = $this->ids($this->demoTeams());
            $morph = (new User)->getMorphClass();
            $usedUsers = $this->used('users', $users, self::BELONGS_TO_USER);

            foreach (array_values(array_diff($users, $usedUsers)) as $id) {
                $this->forget(Technician::ALIAS, $this->ids(DB::table('technicians')->where('user_id', $id)));

                foreach (self::BELONGS_TO_USER as $table) {
                    DB::table($table)->where($table === 'saved_views' ? 'owner_id' : 'user_id', $id)->delete();
                }

                DB::table('sessions')->where('user_id', $id)->delete();
                DB::table('model_has_roles')->where('model_type', $morph)->where('model_id', $id)->delete();
                DB::table('model_has_permissions')->where('model_type', $morph)->where('model_id', $id)->delete();
                DB::table('notifications')->where('notifiable_type', $morph)->where('notifiable_id', $id)->delete();
                DB::table('password_reset_tokens')->where('email', DB::table('users')->where('id', $id)->value('email'))->delete();
                $this->delete('users', $morph, [$id]);
            }

            foreach (DB::table('users')->whereIn('id', $usedUsers)->pluck('name', 'id') as $id => $name) {
                DB::table('users')->where('id', $id)->update(['deactivated_at' => now()]);
                DB::table('sessions')->where('user_id', $id)->delete();
                $kept[] = "{$name}, who can no longer sign in";
            }

            $kept = [...$kept, ...$this->deleteUnused('teams', (new Team)->getMorphClass(), $teams, 'name')];

            $this->giveNumbersBack($numbered);

            return $kept;
        });

        Storage::disk(StoreDocument::DISK)->delete($files);
        app(RefreshAuthorization::class)->handle();

        return $kept;
    }

    /**
     * @return list<int>
     */
    private function demoDeals(): array
    {
        return array_values(array_unique(array_map(intval(...), $this->demoLeads()->whereNotNull('deal_id')->pluck('deal_id')->all())));
    }

    /**
     * The submissions with the mark of `DemoDataSeeder`. One posted by a
     * website has an address, so a visitor cannot mark a real lead.
     */
    private function demoLeads(): Builder
    {
        return DB::table('lead_submissions')->where('payload->'.array_key_first(DemoDataSeeder::MARK), true)->whereNull('ip_address');
    }

    /**
     * @param  list<int>  $deals
     * @return list<int>
     */
    private function demoContacts(array $deals): array
    {
        return $this->ids(DB::table('contacts')
            ->whereIn('id', DB::table('deals')->whereIn('id', $deals)->select('contact_id'))
            ->where('email_normalized', 'like', '%@example.com'));
    }

    private function demoItems(): Builder
    {
        return DB::table('catalogue_items')->whereIn('sku', array_column(DemoDataSeeder::ITEMS, 1));
    }

    private function demoUsers(): Builder
    {
        return DB::table('users')->whereIn('email', DemoDataSeeder::staffEmails());
    }

    private function demoTeams(): Builder
    {
        return DB::table('teams')->where('name', DemoDataSeeder::TEAM);
    }

    /**
     * @param  list<int>  $ids
     */
    private function delete(string $table, string $alias, array $ids): void
    {
        $this->forget($alias, $ids);
        DB::table($table)->whereIn('id', $ids)->delete();
    }

    /**
     * Deletes the rows no other row points at.
     *
     * @param  list<int>  $ids
     * @return list<string> The names of the others
     */
    private function deleteUnused(string $table, string $alias, array $ids, string $name): array
    {
        $used = $this->used($table, $ids);
        $this->delete($table, $alias, array_values(array_diff($ids, $used)));

        return array_values(array_map(strval(...), DB::table($table)->whereIn('id', $used)->pluck($name)->all()));
    }

    /**
     * Which of the rows a foreign key of another row points at.
     *
     * @param  list<int>  $ids
     * @param  list<string>  $except  Tables that do not count
     * @return list<int>
     */
    private function used(string $table, array $ids, array $except = []): array
    {
        $used = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $other) {
            if (in_array($other, $except, true)) {
                continue;
            }

            foreach (Schema::getForeignKeys($other) as $key) {
                if ($key['foreign_table'] === $table) {
                    $used = [...$used, ...DB::table($other)->whereIn($key['columns'][0], $ids)->distinct()->pluck($key['columns'][0])->all()];
                }
            }
        }

        return array_values(array_unique(array_map(intval(...), $used)));
    }

    /**
     * Deletes what points at the records without a foreign key.
     *
     * @param  list<int>  $ids
     */
    private function forget(string $alias, array $ids): void
    {
        foreach (['audit_logs' => 'subject', 'activities' => 'subject', 'public_links' => 'subject', 'scheduled_actions' => 'subject', 'automation_runs' => 'subject', 'taggables' => 'taggable'] as $table => $name) {
            DB::table($table)->where("{$name}_type", $alias)->whereIn("{$name}_id", $ids)->delete();
        }

        foreach (['custom_field_values', 'custom_field_multi_values'] as $table) {
            DB::table($table)->whereIn('field_id', DB::table('custom_fields')->where('entity', $alias)->select('id'))->whereIn('entity_id', $ids)->delete();
        }
    }

    /**
     * When no document is left, the numbers go on where they were before.
     *
     * @param  array<string, int>  $numbered  How many numbers were used, by sequence
     */
    private function giveNumbersBack(array $numbered): void
    {
        foreach ($numbered as $sequence => $count) {
            $table = match ($sequence) {
                Quote::NUMBER_SEQUENCE => 'quotes',
                CreditNote::NUMBER_SEQUENCE => 'credit_notes',
                default => 'invoices',
            };
            $row = DB::table('number_sequences')->where('key', $sequence)->first(['id', 'next_number', 'reset_period']);

            if ($row !== null && $row->reset_period === 'never' && $row->next_number > $count && ! DB::table($table)->whereNotNull('number')->exists()) {
                DB::table('number_sequences')->where('id', $row->id)->update(['next_number' => $row->next_number - $count]);
            }
        }
    }

    /**
     * @return list<int>
     */
    private function ids(Builder $query): array
    {
        return array_values(array_map(intval(...), $query->pluck('id')->all()));
    }
}
