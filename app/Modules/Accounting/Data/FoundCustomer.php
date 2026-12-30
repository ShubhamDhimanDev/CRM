<?php

namespace App\Modules\Accounting\Data;

final readonly class FoundCustomer
{
    /**
     * @param  bool  $isOwn  Whether the CRM made it; one a bookkeeper made is used but never changed
     */
    public function __construct(public string $id, public bool $isOwn) {}
}
