<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A chat opened from a WhatsApp ad counts as a social ad (DES-0036), also on
 * an install that has the standard rule already. A rule somebody changed is
 * left alone.
 */
return new class extends Migration
{
    private const array BEFORE = ['click_ids' => ['fbclid', 'ttclid']];

    private const array AFTER = ['click_ids' => ['fbclid', 'ctwa_clid', 'ttclid']];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->change(self::BEFORE, self::AFTER);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->change(self::AFTER, self::BEFORE);
    }

    /**
     * @param  array<string, list<string>>  $from
     * @param  array<string, list<string>>  $to
     */
    private function change(array $from, array $to): void
    {
        $rule = DB::table('channel_rules')->where('key', 'social_ad_click')->first(['id', 'conditions']);

        if ($rule !== null && json_decode((string) $rule->conditions, associative: true) === $from) {
            DB::table('channel_rules')->where('id', $rule->id)->update(['conditions' => json_encode($to)]);
        }
    }
};
