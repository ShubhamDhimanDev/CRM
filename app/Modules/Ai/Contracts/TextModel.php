<?php

namespace App\Modules\Ai\Contracts;

/**
 * A service that writes text (DES-0045). Integrations implements it for
 * Claude; another service is one more adapter.
 */
interface TextModel
{
    /**
     * The company the material goes to, for staff.
     */
    public function label(): string;

    public function isAvailable(): bool;

    /**
     * Somebody waits for the answer.
     *
     * @param  string  $instructions  What to write, from the CRM alone
     * @param  string  $material  What to write it from. Customers wrote parts of it
     *
     * @throws TextModelFailed
     */
    public function write(string $instructions, string $material): string;
}
